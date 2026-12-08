<?php

namespace Database\Seeders\Demo;

use App\Modules\Fees\Actions\AddUsualFeeHeads;
use App\Modules\Fees\Actions\ApproveFeeStructure;
use App\Modules\Fees\Actions\SaveFeeOption;
use App\Modules\Fees\Actions\SaveFeeStructure;
use App\Modules\Fees\Actions\StructureInstallments;
use App\Modules\Fees\Enums\InstallmentSchedule;
use App\Modules\Fees\Models\FeeHead;
use App\Modules\Fees\Models\FeeStructure;
use App\Modules\Fees\Models\StudentFeeOption;
use App\Modules\Fees\Support\UsualFeeHeads;
use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\BankAccount;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Modules\SchoolSetup\Models\SchoolClass;
use App\Modules\Students\Models\StudentEnrollment;
use App\Platform\Approvals\Approvals;
use App\Platform\Identity\Store\UserDirectory;
use App\Platform\Modules\Modules;
use App\Platform\Tenancy\Models\Organization;
use App\Platform\Tenancy\Models\School;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Fees (decisions 111 and 112): Sri Vidya Chennai has the Fees module on and the usual fee heads,
 * collected for the trust into its SBI account, and fee structures for 2026-27: one for new
 * admissions and one per group of classes, asked for by Karthik (Accountant) and approved by
 * Meenakshi (Principal), except Classes 11 and 12, left as a draft. Approving them gives every
 * student their fee plans (decision 113); students of LKG to Class 7 take the optional Activity
 * Fee. Madurai keeps Fees off; Bharathi's plan does not include it.
 */
class DemoFeesSeeder extends Seeder
{
    /** Name, class codes, admission, then [fee head, amount for the year, schedule] (amounts in rupees). */
    private const STRUCTURES = [
        ['New admissions', ['LKG', 'UKG', '1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12'], 'new', [['Admission Fee', '5000', 'annual'], ['Caution Deposit', '10000', 'annual']]],
        ['LKG and UKG', ['LKG', 'UKG'], 'all', [['Tuition Fee', '30000', 'terms'], ['Examination Fee', '900', 'terms'], ['Activity Fee', '1500', 'annual']]],
        ['Classes 1 to 5', ['1', '2', '3', '4', '5'], 'all', [['Tuition Fee', '42000', 'terms'], ['Examination Fee', '1500', 'terms'], ['Computer Fee', '3000', 'terms'], ['Activity Fee', '1500', 'annual']]],
        ['Classes 6 to 8', ['6', '7', '8'], 'all', [['Tuition Fee', '48000', 'terms'], ['Examination Fee', '1800', 'terms'], ['Computer Fee', '3600', 'terms'], ['Activity Fee', '1800', 'annual']]],
        ['Classes 9 and 10', ['9', '10'], 'all', [['Tuition Fee', '56000', 'terms'], ['Examination Fee', '2400', 'terms'], ['Computer Fee', '3600', 'terms']]],
        ['Classes 11 and 12', ['11', '12'], 'all', [['Tuition Fee', '65000', 'terms'], ['Examination Fee', '2400', 'terms'], ['Computer Fee', '4200', 'terms']]],
    ];

    public function run(Tenancy $tenancy): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The demo data must never be loaded in production.');
        }

        $trust = Organization::on('platform')->where('slug', 'sri-vidya-trust')->firstOrFail();
        $chennai = School::on('platform')->where('slug', 'sri-vidya-chennai')->firstOrFail();

        $tenancy->run(TenantContext::school($trust->id, $chennai->id), function () {
            $modules = app(Modules::class);
            if (! $modules->enabled('fees')) {
                $modules->switchOn('fees');
            }

            if (! FeeHead::query()->exists()) {
                $entity = LegalEntity::query()->where('name', 'Sri Vidya Educational Trust')->firstOrFail();
                $sbi = BankAccount::query()->where('legal_entity_id', $entity->id)->where('bank_name', 'like', 'State Bank%')->firstOrFail();
                app(AddUsualFeeHeads::class)->add($entity->ulid, $sbi->ulid, array_keys(UsualFeeHeads::all()));
            }
        });

        $users = app(UserDirectory::class);
        $karthik = $users->findByLogin('karthik@srividya.example');
        $meenakshi = $users->findByLogin('meenakshi@srividya.example');
        if ($karthik === null || $meenakshi === null) {
            return;
        }
        $asAccountant = TenantContext::school($trust->id, $chennai->id, userId: $karthik->id);
        $tenancy->run($asAccountant, fn () => $this->structures());
        $tenancy->run(TenantContext::school($trust->id, $chennai->id, userId: $meenakshi->id), function () use ($meenakshi) {
            $approvals = app(Approvals::class);
            foreach ($approvals->waitingFor($meenakshi->id)->where('workflow_key', 'fees.structure_approval')->get() as $request) {
                $approvals->approve($request, $meenakshi->id);
            }
        });
        // Approving gave every student their plans (decision 113); now the optional fees they take.
        $tenancy->run($asAccountant, fn () => $this->activityFees());
    }

    /** Students of LKG to Class 7 but RTE admissions take the optional Activity Fee from their first day; Class 8's choices are left to make by hand. */
    private function activityFees(): void
    {
        $activity = FeeHead::query()->where('name', 'Activity Fee')->first();
        if ($activity === null || StudentFeeOption::query()->exists()) {
            return;
        }
        $year = AcademicYear::query()->where('is_current', true)->firstOrFail();
        $classes = SchoolClass::query()->whereIn('code', ['LKG', 'UKG', '1', '2', '3', '4', '5', '6', '7'])->pluck('id');
        $save = app(SaveFeeOption::class);
        // RTE admissions are under no demo structure, so they have no Activity Fee to take.
        $enrollments = StudentEnrollment::query()->with('academicYear')->where('academic_year_id', $year->id)->whereIn('school_class_id', $classes)
            ->whereHas('student', fn ($q) => $q->where('is_rte', false))->orderBy('id')->get();
        foreach ($enrollments as $enrollment) {
            $save->save($enrollment, ['head' => $activity->ulid, 'starts_on' => $enrollment->joined_on->max($year->starts_on)->toDateString()]);
        }
    }

    /** The year's structures, each asked for approval but the last. */
    private function structures(): void
    {
        if (FeeStructure::query()->exists()) {
            return;
        }
        $year = AcademicYear::query()->where('is_current', true)->firstOrFail();
        $classes = SchoolClass::query()->pluck('ulid', 'code');
        $heads = FeeHead::query()->pluck('ulid', 'name');
        $save = app(SaveFeeStructure::class);
        $installments = app(StructureInstallments::class);

        foreach (self::STRUCTURES as $i => [$name, $codes, $admission, $lines]) {
            $structure = $save->create(['academic_year' => $year->ulid, 'name' => $name, 'applies_to' => [
                'classes' => array_map(fn (string $code) => (string) $classes[$code], $codes), 'streams' => [], 'mediums' => [], 'admission' => $admission, 'rte' => 'none',
            ]]);
            foreach ($lines as [$head, $amount, $schedule]) {
                $installments->addHead($structure, (string) $heads[$head], $amount, InstallmentSchedule::from($schedule), 10);
            }
            if ($i < count(self::STRUCTURES) - 1) {
                app(ApproveFeeStructure::class)->ask($structure);
            }
        }
    }
}
