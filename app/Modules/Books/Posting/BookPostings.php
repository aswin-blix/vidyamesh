<?php

namespace App\Modules\Books\Posting;

use App\Modules\Books\Contracts\Posting\AdvanceApplied;
use App\Modules\Books\Contracts\Posting\CashDeposited;
use App\Modules\Books\Contracts\Posting\ChequeCleared;
use App\Modules\Books\Contracts\Posting\FeesAccrued;
use App\Modules\Books\Contracts\Posting\FeesReduced;
use App\Modules\Books\Contracts\Posting\GatewaySettled;
use App\Modules\Books\Contracts\Posting\PaymentReceived;
use App\Modules\Books\Contracts\Posting\PostingEvent;
use App\Modules\Books\Contracts\Posting\RefundApproved;
use App\Modules\Books\Contracts\Posting\RefundPaid;
use App\Modules\Books\Contracts\Postings;
use App\Modules\Books\Models\JournalEntry;
use App\Modules\Books\Posting\Rules\AdvanceAppliedRule;
use App\Modules\Books\Posting\Rules\CashDepositedRule;
use App\Modules\Books\Posting\Rules\ChequeClearedRule;
use App\Modules\Books\Posting\Rules\FeesAccruedRule;
use App\Modules\Books\Posting\Rules\FeesReducedRule;
use App\Modules\Books\Posting\Rules\GatewaySettledRule;
use App\Modules\Books\Posting\Rules\PaymentReceivedRule;
use App\Modules\Books\Posting\Rules\PostingRule;
use App\Modules\Books\Posting\Rules\RefundApprovedRule;
use App\Modules\Books\Posting\Rules\RefundPaidRule;
use App\Modules\SchoolSetup\Enums\AccountingBasis;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * The posting rules of document 10, Section 5 (decision 115): finds the rule for the event, takes
 * the lines for the entity's accounting basis, and posts them through the journal.
 */
final class BookPostings implements Postings
{
    /** @var array<class-string<PostingEvent>, class-string<PostingRule>> */
    private const RULES = [
        FeesAccrued::class => FeesAccruedRule::class,
        FeesReduced::class => FeesReducedRule::class,
        PaymentReceived::class => PaymentReceivedRule::class,
        AdvanceApplied::class => AdvanceAppliedRule::class,
        ChequeCleared::class => ChequeClearedRule::class,
        CashDeposited::class => CashDepositedRule::class,
        GatewaySettled::class => GatewaySettledRule::class,
        RefundApproved::class => RefundApprovedRule::class,
        RefundPaid::class => RefundPaidRule::class,
    ];

    public function __construct(private readonly Journal $journal) {}

    public function record(PostingEvent $event): ?JournalEntry
    {
        $rule = $this->rule($event);
        $lines = match ($this->basis($event)) {
            AccountingBasis::Accrual => $rule->accrual($event),
            AccountingBasis::Cash => $rule->cash($event),
        };
        if ($lines === []) {
            return null;
        }

        return $this->journal->post($event->entity, $event->date, $rule->voucher(), $event->key(), $event->source, $event->narration, $lines);
    }

    public function reverse(PostingEvent $original, CarbonImmutable $date, string $narration): ?JournalEntry
    {
        $this->rule($original);
        $entry = JournalEntry::query()->where('legal_entity_id', $original->entity->id)->where('source_type', $original->source->getMorphClass())
            ->where('source_id', $original->source->getKey())->where('event_key', $original->key())->first();

        return $entry === null ? null : $this->journal->reverse($entry, $date, $narration);
    }

    private function rule(PostingEvent $event): PostingRule
    {
        $class = self::RULES[$event::class] ?? throw new LogicException('No posting rule for '.$event::class.'.');

        return new $class;
    }

    private function basis(PostingEvent $event): AccountingBasis
    {
        return $event->entity->accounting_basis
            ?? throw ValidationException::withMessages(['entity' => __('accounting.basis_not_chosen', ['name' => $event->entity->name])]);
    }
}
