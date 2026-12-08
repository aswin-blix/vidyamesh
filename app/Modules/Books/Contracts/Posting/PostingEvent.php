<?php

namespace App\Modules\Books\Contracts\Posting;

use App\Modules\SchoolSetup\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A money event for the books: whose books, the day, the record it came from, the words of the
 * entry, and the student (or other party) whose balance it moves. An event posts once for its
 * source: `key()` names it, with `$occasion` telling apart two events of one kind on one record
 * (the accruals of a student's demands on different days, say).
 */
abstract readonly class PostingEvent
{
    public function __construct(
        public LegalEntity $entity,
        public CarbonImmutable $date,
        public Model $source,
        public string $narration,
        public ?Model $party = null,
        public ?string $occasion = null,
    ) {}

    /** The kind of event, such as `fees.accrued`. */
    abstract protected function kind(): string;

    public function key(): string
    {
        return $this->occasion === null ? $this->kind() : "{$this->kind()}:{$this->occasion}";
    }
}
