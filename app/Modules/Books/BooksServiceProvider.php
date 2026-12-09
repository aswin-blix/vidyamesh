<?php

namespace App\Modules\Books;

use App\Modules\Books\Actions\BookClearingAccounts;
use App\Modules\Books\Approvals\PeriodLockHandler;
use App\Modules\Books\Contracts\ClearingAccounts;
use App\Modules\Books\Contracts\Postings;
use App\Modules\Books\Models\Account;
use App\Modules\Books\Models\AccountMapping;
use App\Modules\Books\Models\FiscalPeriod;
use App\Modules\Books\Models\FiscalYear;
use App\Modules\Books\Posting\BookPostings;
use App\Platform\Approvals\Approvals;
use App\Platform\Approvals\StepDefinition;
use App\Platform\Approvals\WorkflowDefinition;
use App\Platform\Audit\AuditSubjects;
use App\Platform\Modules\ModuleServiceProvider;

/**
 * Books (decision 110): each legal entity's books, a core module. Phase 4a M1 part A: fiscal
 * years and months, the chart of accounts, and the journal with the database's guarantees. The
 * posting rules (part B) wait for the accountant's review of document 10.
 */
class BooksServiceProvider extends ModuleServiceProvider
{
    /** Locking a month of the books: the Accountant asks, the Principal approves (document 08, Section 4). */
    public const PERIOD_LOCK_WORKFLOW = 'books.period_lock';

    protected function declarations(): void
    {
        $this->routes(__DIR__.'/routes.php');
        Approvals::define(new WorkflowDefinition(self::PERIOD_LOCK_WORKFLOW, 'accounting.lock_workflow', PeriodLockHandler::class, [new StepDefinition('principal')]));
        AuditSubjects::register('fiscal_year', FiscalYear::class);
        AuditSubjects::register('fiscal_period', FiscalPeriod::class);
        AuditSubjects::register('account', Account::class);
        AuditSubjects::register('account_mapping', AccountMapping::class);
        // How Fees and later modules post to the books (decision 115).
        $this->contract(Postings::class, BookPostings::class, whenOff: BookPostings::class);
        // A payment gateway account's clearing account (decision 124).
        $this->contract(ClearingAccounts::class, BookClearingAccounts::class, whenOff: BookClearingAccounts::class);
    }
}
