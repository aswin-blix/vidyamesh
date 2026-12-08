<?php

namespace App\Modules\Fees\Counter;

use App\Modules\Fees\FeesServiceProvider;
use App\Modules\Fees\Models\Payment;
use App\Modules\Fees\Models\PaymentAllocation;
use App\Modules\Fees\Models\Receipt;
use App\Modules\Guardians\Models\GuardianLink;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentEnrollment;
use App\Platform\Documents\DataField;
use App\Platform\Documents\Documents;
use App\Platform\Documents\Rendering\DocumentFilters;
use App\Platform\Identity\Store\UserDirectory;
use App\Platform\Messaging\Contracts\MessageRecipient;
use App\Platform\Messaging\Messaging;
use App\Platform\Messaging\Recipients;
use App\Platform\Sequences\Sequences;
use App\Platform\Tenancy\Models\School;
use App\Platform\Tenancy\Tenancy;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Receipts for payments (decision 120; document 10, Section 3.6): one a payment, numbered in its
 * legal entity's series for the financial year of the day the money was received, and printed
 * through the document engine, which keeps what it printed and a verification code. The only
 * writer of `receipts`.
 */
final class Receipts
{
    public function __construct(
        private readonly Sequences $sequences,
        private readonly Documents $documents,
        private readonly UserDirectory $users,
        private readonly Tenancy $tenancy,
        private readonly Messaging $messaging,
    ) {}

    /**
     * The merge fields of a receipt, for the template editor, with samples.
     *
     * @return list<DataField>
     */
    public static function fields(): array
    {
        $f = fn (string $path, string|int|array|null $sample) => new DataField($path, "fees.receipt.fields.{$path}", $sample);

        return [
            $f('entity.name', 'Sri Vidya Educational Trust'),
            $f('entity.address', '14, Bazaar Street, T. Nagar, Chennai 600017'),
            $f('entity.pan', 'AAATS1234F'),
            $f('entity.gstin', '33AAATS1234F1Z0'),
            $f('receipt.date', '2026-12-08'),
            $f('receipt.financial_year', '2026-27'),
            $f('receipt.amount', '12500.00'),
            $f('receipt.mode', 'Cheque'),
            $f('receipt.reference', '004512'),
            $f('receipt.bank', null),
            $f('receipt.cheque_bank', 'Indian Bank'),
            $f('receipt.cheque_date', '2026-12-08'),
            $f('receipt.advance', '0.00'),
            $f('receipt.remarks', null),
            $f('receipt.cashier', 'Karthik Subramanian'),
            $f('payer.name', 'R. Murugan'),
            $f('students', [['name' => 'Kavya Murugan', 'admission_no' => '0412', 'class' => 'Class 6 A']]),
            $f('lines', [['student' => 'Kavya Murugan', 'head' => 'Tuition Fee', 'label' => 'Term 2', 'amount' => '12500.00']]),
        ];
    }

    /** The financial year (April to March) holding a day, such as 2026-27. */
    public static function financialYear(CarbonImmutable $day): string
    {
        $start = $day->month >= 4 ? $day->year : $day->year - 1;

        return sprintf('%d-%02d', $start, ($start + 1) % 100);
    }

    /** The payment's receipt: issued now, or the one it already has. */
    public function issue(Payment $payment, string $language = 'en'): Receipt
    {
        return DB::transaction(function () use ($payment, $language) {
            $existing = Receipt::query()->where('payment_id', $payment->id)->first();
            if ($existing !== null) {
                return $existing;
            }
            $payment->loadMissing(['legalEntity', 'student', 'payer', 'bankAccount', 'allocations.demand.head', 'allocations.demand.student', 'advanceEntries']);
            $year = self::financialYear($payment->received_on);
            $number = $this->sequences->next(FeesServiceProvider::RECEIPT_SERIES, entity: $payment->legal_entity_id, period: substr($year, 2));
            $data = $this->data($payment, $year);
            $document = $this->documents->generate(FeesServiceProvider::RECEIPT_DOCUMENT, $payment, $data, $number, $data['payer']['name'], $language);

            return Receipt::query()->create([
                'payment_id' => $payment->id, 'student_id' => $payment->student_id, 'legal_entity_id' => $payment->legal_entity_id,
                'financial_year' => $year, 'receipt_no' => $number, 'amount' => (string) $payment->amount, 'generated_document_id' => $document->id,
                'status' => Receipt::ISSUED, 'issued_by' => $this->tenancy->require()->userId, 'issued_at' => CarbonImmutable::now('UTC'),
            ]);
        });
    }

    /**
     * Tells the family the money was received (decision 121), with the link where anyone can check
     * the receipt: to the guardian who paid, or else to those who pay the student's fees, by
     * email, SMS or WhatsApp as each can be reached. Answers how many guardians it went to.
     */
    public function send(Receipt $receipt): int
    {
        $receipt->loadMissing(['payment.legalEntity', 'payment.allocations.demand.student', 'student', 'document']);
        $payment = $receipt->payment;
        $recipients = $this->recipients($payment);
        if ($recipients === []) {
            return 0;
        }
        $school = School::query()->findOrFail($this->tenancy->require()->schoolId);
        $students = $payment->allocations->toBase()->map(fn (PaymentAllocation $a) => $a->demand->student->full_name)->push($receipt->student->full_name)->unique()->values()->all();
        $this->messaging->to($recipients)->about($receipt)->template(FeesServiceProvider::RECEIPT_MESSAGE, [
            'name' => $payment->payer !== null ? $payment->payer->full_name : $receipt->student->full_name,
            'amount' => DocumentFilters::inr((string) $receipt->amount),
            'number' => $receipt->receipt_no,
            'date' => $payment->received_on->format('d/m/Y'),
            'students' => implode(', ', $students),
            'entity' => $payment->legalEntity->name,
            'link' => $this->documents->verificationUrl($school, $receipt->document->verification_code),
        ])->send();

        return count($recipients);
    }

    /**
     * Who hears about a payment: the guardian who paid, or else every guardian who pays the student's fees.
     *
     * @return list<MessageRecipient>
     */
    public function recipients(Payment $payment): array
    {
        $guardians = $payment->payer_guardian_id !== null ? [$payment->payer_guardian_id]
            : GuardianLink::query()->active()->where('student_id', $payment->student_id)->where('is_fee_payer', true)->pluck('guardian_id')->unique()->values()->all();

        return array_values(array_filter(array_map(fn (int $id) => Recipients::find('guardian', $id), $guardians)));
    }

    /** @return array<string, mixed> what the receipt prints */
    private function data(Payment $payment, string $year): array
    {
        $entity = $payment->legalEntity;
        $studentIds = $payment->allocations->pluck('student_id')->push($payment->student_id)->unique()->values();
        $students = Student::query()->whereIn('id', $studentIds)->get()->keyBy('id');
        $classes = StudentEnrollment::query()->with('section.schoolClass', 'section.stream')->whereIn('student_id', $studentIds)
            ->whereHas('academicYear', fn ($q) => $q->where('is_current', true))->get()->keyBy('student_id');
        $cashier = $payment->collected_by === null ? null : $this->users->find($payment->collected_by);

        return [
            'entity' => ['name' => $entity->name, 'address' => $entity->address, 'pan' => $entity->pan, 'gstin' => $entity->gstin],
            'receipt' => [
                'date' => $payment->received_on->toDateString(),
                'financial_year' => $year,
                'amount' => (string) $payment->amount,
                'mode' => __("fees.receipt.modes.{$payment->mode->value}"),
                'reference' => $payment->reference_no,
                'bank' => $payment->bankAccount === null ? null : "{$payment->bankAccount->bank_name} {$payment->bankAccount->maskedNumber()}",
                // A cheque or draft: the bank it is drawn on and its date, subject to realisation (decision 122).
                'cheque_bank' => $payment->cheque?->bank_name,
                'cheque_date' => $payment->cheque?->cheque_date->toDateString(),
                'advance' => (string) $payment->advanceEntries->reduce(fn (BigDecimal $sum, $e) => $sum->plus((string) $e->amount), BigDecimal::zero())->toScale(2),
                'remarks' => $payment->remarks,
                'cashier' => $cashier?->name,
            ],
            'payer' => ['name' => $payment->payer !== null ? $payment->payer->full_name : $payment->student->full_name],
            'students' => $studentIds->map(fn (int $id) => [
                'name' => $students[$id]->full_name,
                'admission_no' => (string) $students[$id]->admission_no,
                'class' => $classes->get($id)?->section->label(),
            ])->all(),
            'lines' => $payment->allocations->map(fn (PaymentAllocation $a) => [
                'student' => $a->demand->student->full_name, 'head' => $a->demand->head->name, 'label' => $a->demand->label, 'amount' => (string) $a->amount,
            ])->values()->all(),
        ];
    }
}
