<?php

namespace App\Modules\Books\Posting;

use App\Modules\Books\Enums\PeriodStatus;
use App\Modules\Books\Enums\VoucherType;
use App\Modules\Books\Models\Account;
use App\Modules\Books\Models\AccountMapping;
use App\Modules\Books\Models\FiscalPeriod;
use App\Modules\Books\Models\JournalEntry;
use App\Modules\Books\Models\JournalLine;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Platform\Tenancy\Tenancy;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Writes the journal (decision 110): the only way an entry is posted. The posting rules (what an
 * event debits and credits, Phase 4a M1 part B, after the accountant's review of document 10)
 * call it; nothing else writes `journal_entries` or `journal_lines`.
 *
 * An entry is posted once per event of its source record: posting it again answers the entry
 * already made. It goes into the open month of the entity's books that holds its date, for the
 * campus of the context (none in organization scope), by the person in the context (none for the
 * daily run, which posts demands reaching their accrual date, decision 116). The database
 * checks all of this again, balances the entry when the transaction commits, numbers it from its
 * year and never lets it change; a correction is a reversing entry.
 */
final class Journal
{
    public function __construct(private readonly Tenancy $tenancy) {}

    /** @param  list<Line>  $lines */
    public function post(LegalEntity $entity, CarbonImmutable $date, VoucherType $type, string $eventKey, Model $source, string $narration, array $lines, ?JournalEntry $reverses = null): JournalEntry
    {
        $context = $this->tenancy->require();
        // The person in the context; none for the daily run, which posts what falls due by date (decision 116).
        $userId = $context->userId;
        $this->assertBalanced($lines);
        if ($entity->accounting_basis === null) {
            throw ValidationException::withMessages(['entity' => __('accounting.basis_not_chosen', ['name' => $entity->name])]);
        }
        $existing = $this->existing($entity, $source, $eventKey);
        if ($existing !== null) {
            return $existing;
        }
        $period = $this->openPeriod($entity, $date);
        $accounts = array_map(fn (Line $line) => $this->account($entity, $line->account), $lines);

        try {
            return DB::transaction(function () use ($entity, $date, $type, $eventKey, $source, $narration, $lines, $reverses, $period, $accounts, $context, $userId) {
                $entry = new JournalEntry([
                    'legal_entity_id' => $entity->id, 'fiscal_year_id' => $period->fiscal_year_id, 'fiscal_period_id' => $period->id,
                    'entry_date' => $date->toDateString(), 'voucher_type' => $type, 'event_key' => $eventKey,
                    'source_type' => $source->getMorphClass(), 'source_id' => $source->getKey(), 'narration' => mb_substr($narration, 0, 300),
                    'reverses_entry_id' => $reverses?->id, 'posted_by' => $userId, 'posted_at' => now(),
                ]);
                // The campus is the cost centre: the school of the context, never one asked for.
                $entry->setAttribute('school_id', $context->isSchool() ? $context->schoolId : null);
                $entry->save();
                foreach ($lines as $i => $line) {
                    $row = new JournalLine([
                        'journal_entry_id' => $entry->id, 'account_id' => $accounts[$i]->id,
                        'debit' => (string) $line->debit, 'credit' => (string) $line->credit,
                        'party_type' => $line->party?->getMorphClass(), 'party_id' => $line->party?->getKey(),
                        'narration' => $line->narration === null ? null : mb_substr($line->narration, 0, 300),
                    ]);
                    $row->setAttribute('school_id', $entry->school_id);
                    $row->save();
                }

                return $entry->refresh();
            });
        } catch (UniqueConstraintViolationException) {
            // Posted meanwhile by another request: the event posts once.
            return $this->existing($entity, $source, $eventKey) ?? throw new LogicException('The entry was posted twice and cannot be found.');
        }
    }

    /** A correction: the same lines the other way round, dated in an open month, linked to the original. */
    public function reverse(JournalEntry $entry, CarbonImmutable $date, string $narration): JournalEntry
    {
        $entry->loadMissing('lines.account');
        $entity = LegalEntity::query()->findOrFail($entry->legal_entity_id);
        // The same accounts the other way round, each for the same party.
        $lines = $entry->lines->map(fn (JournalLine $l) => new Line($l->account, $l->credit, $l->debit,
            $l->party_type === null ? null : new SourceRef($l->party_type, (int) $l->party_id), $l->narration))->all();

        return $this->post($entity, $date, $entry->voucher_type, "{$entry->event_key}.reversed", $this->sourceOf($entry), $narration, array_values($lines), $entry);
    }

    /** The account a rule asks for by system key, or the account given, if it is one of the entity's. */
    public function account(LegalEntity $entity, Account|string $account): Account
    {
        if ($account instanceof Account) {
            if ($account->legal_entity_id !== $entity->id) {
                throw new LogicException("Account {$account->code} is not in the books of {$entity->name}.");
            }

            return $account;
        }
        $mapped = AccountMapping::query()->with('account')->where('legal_entity_id', $entity->id)->where('system_key', $account)->first()?->account;

        return $mapped ?? throw ValidationException::withMessages(['entity' => __('accounting.no_mapping', ['key' => $account, 'name' => $entity->name])]);
    }

    /** The open month of the entity's books holding this day. */
    public function openPeriod(LegalEntity $entity, CarbonImmutable $date): FiscalPeriod
    {
        $period = FiscalPeriod::query()->with('fiscalYear')->where('legal_entity_id', $entity->id)
            ->where('starts_on', '<=', $date->toDateString())->where('ends_on', '>=', $date->toDateString())->first()
            ?? throw ValidationException::withMessages(['date' => __('accounting.no_year_for', ['date' => $date->format('d/m/Y'), 'name' => $entity->name])]);
        if ($period->status !== PeriodStatus::Open || $period->fiscalYear->status->value !== 'open') {
            throw ValidationException::withMessages(['date' => __('accounting.period_locked', ['period' => $period->name])]);
        }

        return $period;
    }

    /** @param  list<Line>  $lines */
    private function assertBalanced(array $lines): void
    {
        $debits = BigDecimal::zero();
        $credits = BigDecimal::zero();
        foreach ($lines as $line) {
            $debits = $debits->plus($line->debit);
            $credits = $credits->plus($line->credit);
        }
        if (count($lines) < 2 || ! $debits->isEqualTo($credits)) {
            throw new LogicException("An entry must balance: debits {$debits}, credits {$credits}.");
        }
    }

    private function existing(LegalEntity $entity, Model $source, string $eventKey): ?JournalEntry
    {
        return JournalEntry::query()->where('legal_entity_id', $entity->id)->where('source_type', $source->getMorphClass())
            ->where('source_id', $source->getKey())->where('event_key', $eventKey)->first();
    }

    /** The original's source, for its reversal: the same record, under the event "….reversed". */
    private function sourceOf(JournalEntry $entry): Model
    {
        return new SourceRef($entry->source_type, $entry->source_id);
    }
}
