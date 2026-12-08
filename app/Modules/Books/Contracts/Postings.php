<?php

namespace App\Modules\Books\Contracts;

use App\Modules\Books\Contracts\Posting\PostingEvent;
use App\Modules\Books\Models\JournalEntry;
use Carbon\CarbonImmutable;

/**
 * How another module's money events reach the books (decision 115; document 10, Section 5). A
 * module says what happened, in the words of this folder's events, and never names an account
 * but the fee head's own; the rule for the event and the entity's accounting basis decides the
 * lines. Call it inside the transaction that records the event, so that the record and its entry
 * stand or fall together; it refuses (and so fails the caller) when the entity has no basis, the
 * day has no open month, or a mapped account is missing.
 */
interface Postings
{
    /** Posts the event once; answers the entry, or null when the basis posts nothing for it (cash basis, a demand). */
    public function record(PostingEvent $event): ?JournalEntry;

    /** Reverses what the event posted (a bounced cheque, a cancelled receipt), once; null when it posted nothing. */
    public function reverse(PostingEvent $original, CarbonImmutable $date, string $narration): ?JournalEntry;
}
