<?php

namespace App\Modules\Fees;

use App\Modules\Fees\Approvals\ConcessionHandler;
use App\Modules\Fees\Approvals\FeeStructureHandler;
use App\Modules\Fees\Approvals\ReceiptCancellationHandler;
use App\Modules\Fees\Approvals\WaiverHandler;
use App\Modules\Fees\Contracts\Charges;
use App\Modules\Fees\Controls\FeeControls;
use App\Modules\Fees\Counter\Counter;
use App\Modules\Fees\Counter\Receipts;
use App\Modules\Fees\Demands\ChargePoster;
use App\Modules\Fees\Demands\ChargesOff;
use App\Modules\Fees\Demands\Demands;
use App\Modules\Fees\Imports\OpeningBalanceImporter;
use App\Modules\Fees\Listeners\FollowEnrollment;
use App\Modules\Fees\Models\CashDeposit;
use App\Modules\Fees\Models\CashierSession;
use App\Modules\Fees\Models\ConcessionType;
use App\Modules\Fees\Models\FeeGroup;
use App\Modules\Fees\Models\FeeHead;
use App\Modules\Fees\Models\FeeStructure;
use App\Modules\Fees\Models\GatewayAccount;
use App\Modules\Fees\Models\LateFeeRule;
use App\Modules\Fees\Models\StudentConcession;
use App\Modules\Fees\Models\StudentFeeOption;
use App\Modules\Fees\Models\StudentFeePlan;
use App\Modules\Fees\Payments\Advances;
use App\Modules\Fees\Plans\FeePlans;
use App\Modules\Fees\Policies\CashDepositPolicy;
use App\Modules\Students\Events\EnrollmentChanged;
use App\Platform\Approvals\Approvals;
use App\Platform\Approvals\StepDefinition;
use App\Platform\Approvals\WorkflowDefinition;
use App\Platform\Audit\AuditSubjects;
use App\Platform\Documents\DocumentType;
use App\Platform\Documents\DocumentTypes;
use App\Platform\Documents\Paper;
use App\Platform\Files\FileCategories;
use App\Platform\Files\FileCategory;
use App\Platform\Imports\ImporterDefinition;
use App\Platform\Imports\Importers;
use App\Platform\Messaging\Enums\Channel;
use App\Platform\Messaging\Enums\MessageCategory;
use App\Platform\Messaging\MessageTemplates;
use App\Platform\Messaging\TemplateDefinition;
use App\Platform\Modules\ModuleServiceProvider;
use App\Platform\Sequences\Enums\ResetRule;
use App\Platform\Sequences\SequenceFormat;
use App\Platform\Sequences\Sequences;
use App\Platform\Sequences\SeriesDefinition;
use Illuminate\Support\Facades\Gate;

/**
 * Fees (decision 111), an optional module. Phase 4a M2 part A: fee groups and fee heads; part B:
 * fee structures and installments, approved by the Principal (decision 112); part C: each
 * student's fee plans, pro-rata and optional fees (decision 113); part D: concessions with
 * approval and late fee rules (decision 114). Phase 4a M3 part A: each student's demands, with
 * concessions as adjustments, put in the books on their accrual date (decision 116); part B: the
 * charge posting API, charges by hand, late fees assessed, waivers and write-offs (decision 117);
 * part C: payments and advances (decision 118); part D: opening balances, arrears and the nightly
 * controls (decision 119). Phase 4a M4 part A: the fee counter and receipts (decision 120); part B:
 * cancelling and sending receipts (decision 121); part C: cheques (decision 122); part D: day-end
 * closing and cash deposits (decision 123). Phase 4a M5 part A: gateway accounts (decision 124).
 */
class FeesServiceProvider extends ModuleServiceProvider
{
    public const STRUCTURE_WORKFLOW = 'fees.structure_approval';

    public const CONCESSION_WORKFLOW = 'fees.concession';

    public const WAIVER_WORKFLOW = 'fees.waiver';

    public const WRITE_OFF_WORKFLOW = 'fees.write_off';

    public const RECEIPT_SERIES = 'fees.receipt';

    public const RECEIPT_DOCUMENT = 'fees.receipt';

    public const RECEIPT_CANCELLATION_WORKFLOW = 'fees.receipt_cancellation';

    public const RECEIPT_MESSAGE = 'fees.receipt_issued';

    public const CHEQUE_BOUNCED_MESSAGE = 'fees.cheque_bounced';

    public const DEPOSIT_SLIP_FILES = 'fees.deposit_slip';

    protected function declarations(): void
    {
        $this->routes(__DIR__.'/routes.php');
        AuditSubjects::register('fee_group', FeeGroup::class);
        AuditSubjects::register('fee_head', FeeHead::class);
        AuditSubjects::register('fee_structure', FeeStructure::class);
        Approvals::define(new WorkflowDefinition(self::STRUCTURE_WORKFLOW, 'fees.structure_workflow', FeeStructureHandler::class, [new StepDefinition('principal')]));

        // Each student's fees (decision 113): follow their year as it changes, and catch up every
        // night with what changed while Fees was off.
        AuditSubjects::register('student_fee_plan', StudentFeePlan::class);
        AuditSubjects::register('student_fee_option', StudentFeeOption::class);
        $this->listen(EnrollmentChanged::class, FollowEnrollment::class);
        // Concessions, approved by the Principal above ₹5,000 of the year's fees (decision 114;
        // document 08, Section 4); late fee rules.
        AuditSubjects::register('concession_type', ConcessionType::class);
        AuditSubjects::register('student_concession', StudentConcession::class);
        AuditSubjects::register('late_fee_rule', LateFeeRule::class);
        Approvals::define(new WorkflowDefinition(self::CONCESSION_WORKFLOW, 'fees.concession_workflow', ConcessionHandler::class, [new StepDefinition('principal', minAmount: '5000.00')]));

        // The charge posting API (decision 117), and waivers and write-offs: a waiver above ₹500 by
        // the Accountant, every write-off by the Principal (document 08, Section 4).
        $this->contract(Charges::class, ChargePoster::class, whenOff: ChargesOff::class);
        Approvals::define(new WorkflowDefinition(self::WAIVER_WORKFLOW, 'fees.waiver_workflow', WaiverHandler::class, [new StepDefinition('accountant', minAmount: '500.01')]));
        Approvals::define(new WorkflowDefinition(self::WRITE_OFF_WORKFLOW, 'fees.write_off_workflow', WaiverHandler::class, [new StepDefinition('principal')]));

        // What students owed before the school moved to Vidyamesh (decision 119).
        // The fee counter and receipts (decision 120): numbered per legal entity and financial year.
        Sequences::define(new SeriesDefinition(self::RECEIPT_SERIES, 'fees.receipt.series', new SequenceFormat('R/{period}/', 5), ResetRule::PerPeriod));
        DocumentTypes::define(new DocumentType(self::RECEIPT_DOCUMENT, 'fees.receipt.document', Receipts::fields(), resource_path('documents/fee_receipt'),
            'fees.receipt.view', 'fees.payment.collect', keepFile: false, paper: new Paper('A5', 'portrait', 10), cancelledByModule: true));
        AuditSubjects::register('cashier_session', CashierSession::class);
        // Cancelling a receipt, always approved by the Accountant (document 08, Section 4), and the
        // message that tells the family a payment was received (decision 121).
        Approvals::define(new WorkflowDefinition(self::RECEIPT_CANCELLATION_WORKFLOW, 'fees.receipt_cancellation_workflow', ReceiptCancellationHandler::class, [new StepDefinition('accountant')]));
        MessageTemplates::define(new TemplateDefinition(self::RECEIPT_MESSAGE, MessageCategory::Transactional, ['name', 'amount', 'number', 'date', 'students', 'entity', 'link'], [Channel::Email, Channel::Sms, Channel::WhatsApp]));
        // A bounced cheque, with what is now to be paid (decision 122).
        MessageTemplates::define(new TemplateDefinition(self::CHEQUE_BOUNCED_MESSAGE, MessageCategory::Transactional, ['name', 'amount', 'number', 'date', 'reason', 'due', 'entity'], [Channel::Email, Channel::Sms, Channel::WhatsApp]));

        // Day-end closing (decision 123): a difference in the cash counted is reported; a cash deposit
        // keeps a photo of the bank's slip, which those who see day-end closing may open.
        MessageTemplates::define(new TemplateDefinition(Counter::DIFFERENCE_MESSAGE, MessageCategory::Service, ['cashier', 'date', 'expected', 'counted', 'difference', 'reason'], [Channel::InApp, Channel::Email]));
        FileCategories::define(new FileCategory(self::DEPOSIT_SLIP_FILES, ['application/pdf' => ['pdf'], 'image/png' => ['png'], 'image/jpeg' => ['jpg', 'jpeg'], 'image/webp' => ['webp']], 5 * 1024 * 1024, 'fees.cash.deposit'));
        Gate::policy(CashDeposit::class, CashDepositPolicy::class);

        // Online payments (decision 124): each legal entity's merchant account; changes are audited, the secrets never shown.
        AuditSubjects::register('gateway_account', GatewayAccount::class);

        // Differences the nightly controls find, for the people who manage the books (decision 119).
        MessageTemplates::define(new TemplateDefinition('fees.controls_failed', MessageCategory::Service, ['count', 'date', 'checks'], [Channel::InApp, Channel::Email]));

        Importers::define(new ImporterDefinition('fee_opening_balances', 'fees.import.title', OpeningBalanceImporter::class, 'fees.opening.import'));

        $this->everySchool('fees:plans', 'Bring each student\'s fee plans in step with the approved fee structures',
            fn () => app(FeePlans::class)->syncOpenYears(),
            fn ($event) => $event->dailyAt('02:30')->timezone('Asia/Kolkata'));
        // Demands reaching their accrual date go into the books (decision 116), with any that waited.
        $this->everySchool('fees:accruals', 'Put the fee demands whose accrual date has come in the books',
            function () {
                app(Demands::class)->accrueDue();
            },
            fn ($event) => $event->dailyAt('03:00')->timezone('Asia/Kolkata'));
        // Advance balances applied to the dues that have fallen due (decision 118), after the accruals.
        $this->everySchool('fees:advances', 'Apply students\' advance balances to the dues that have fallen due',
            function () {
                app(Advances::class)->applyDue();
            },
            fn ($event) => $event->dailyAt('03:15')->timezone('Asia/Kolkata'));
        // The nightly controls of document 10, Section 9 (decision 119), after the night's postings.
        $this->everySchool('fees:controls', 'Check what Fees put in the books against the fee records',
            function () {
                app(FeeControls::class)->run();
            },
            fn ($event) => $event->dailyAt('04:00')->timezone('Asia/Kolkata'));
    }
}
