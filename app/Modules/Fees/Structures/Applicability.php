<?php

namespace App\Modules\Fees\Structures;

use App\Modules\Fees\Plans\EnrollmentFacts;
use App\Modules\SchoolSetup\Models\SchoolClass;
use App\Modules\SchoolSetup\Models\Section;
use App\Modules\SchoolSetup\Models\Stream;
use Illuminate\Validation\ValidationException;

/**
 * Which students a fee structure applies to (decision 112): classes, and optionally streams and
 * mediums, new or continuing students, and RTE students or the others. Empty streams or mediums
 * mean all. Kept on the structure as internal IDs; the API speaks public IDs.
 */
final class Applicability
{
    public const ADMISSION = ['all', 'new', 'continuing'];

    public const RTE = ['all', 'only', 'none'];

    /**
     * @param  list<int>  $classes
     * @param  list<int>  $streams
     * @param  list<string>  $mediums
     */
    public function __construct(
        public readonly array $classes,
        public readonly array $streams,
        public readonly array $mediums,
        public readonly string $admission,
        public readonly string $rte,
    ) {}

    /** @param  array{classes?: list<string>, streams?: list<string>, mediums?: list<string>, admission?: string, rte?: string}  $input  public IDs */
    public static function fromInput(array $input): self
    {
        $classUlids = array_values(array_unique($input['classes'] ?? []));
        $classes = SchoolClass::query()->whereIn('ulid', $classUlids)->whereNull('archived_at')->orderBy('level')->pluck('id')->all();
        if ($classes === [] || count($classes) !== count($classUlids)) {
            throw ValidationException::withMessages(['applies_to.classes' => __('fees.classes_unknown')]);
        }
        $streamUlids = array_values(array_unique($input['streams'] ?? []));
        $streams = Stream::query()->whereIn('ulid', $streamUlids)->whereNull('archived_at')->orderBy('id')->pluck('id')->all();
        if (count($streams) !== count($streamUlids)) {
            throw ValidationException::withMessages(['applies_to.streams' => __('fees.streams_unknown')]);
        }
        $mediums = array_values(array_unique($input['mediums'] ?? []));
        sort($mediums);
        // The mediums the school teaches in: those of its sections.
        if ($mediums !== [] && array_diff($mediums, Section::query()->distinct()->pluck('medium')->all()) !== []) {
            throw ValidationException::withMessages(['applies_to.mediums' => __('fees.mediums_unknown')]);
        }

        return new self(array_values(array_map('intval', $classes)), array_values(array_map('intval', $streams)), $mediums, $input['admission'] ?? 'all', $input['rte'] ?? 'all');
    }

    /** @param  array{classes: list<int>, streams: list<int>, mediums: list<string>, admission: string, rte: string}  $stored */
    public static function fromStored(array $stored): self
    {
        return new self($stored['classes'], $stored['streams'], $stored['mediums'], $stored['admission'], $stored['rte']);
    }

    /** @return array{classes: list<int>, streams: list<int>, mediums: list<string>, admission: string, rte: string} */
    public function toStored(): array
    {
        return ['classes' => $this->classes, 'streams' => $this->streams, 'mediums' => $this->mediums, 'admission' => $this->admission, 'rte' => $this->rte];
    }

    /** Whether it applies to this student's year (decision 113). */
    public function admits(EnrollmentFacts $student): bool
    {
        return in_array($student->classId, $this->classes, true)
            && ($this->streams === [] || in_array($student->streamId, $this->streams, true))
            && ($this->mediums === [] || in_array($student->medium, $this->mediums, true))
            && ($this->admission === 'all' || ($this->admission === 'new') === $student->isNew)
            && ($this->rte === 'all' || ($this->rte === 'only') === $student->isRte);
    }

    /** Whether some student could be under both: then the two may not share a fee head. */
    public function overlaps(self $other): bool
    {
        $meet = fn (array $a, array $b) => $a === [] || $b === [] || array_intersect($a, $b) !== [];
        $either = fn (string $a, string $b) => $a === 'all' || $b === 'all' || $a === $b;

        return array_intersect($this->classes, $other->classes) !== []
            && $meet($this->streams, $other->streams)
            && $meet($this->mediums, $other->mediums)
            && $either($this->admission, $other->admission)
            && $either($this->rte, $other->rte);
    }
}
