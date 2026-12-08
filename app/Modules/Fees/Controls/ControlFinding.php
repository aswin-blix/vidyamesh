<?php

namespace App\Modules\Fees\Controls;

/**
 * One difference the nightly controls found (decision 119): which check, in whose books, for
 * which student (null for an entity-wide figure), what the fee records say and what the books say.
 */
final readonly class ControlFinding
{
    public function __construct(
        public string $check,
        public string $entity,
        public ?string $student,
        public string $expected,
        public string $found,
    ) {}

    /** @return array{check: string, entity: string, student: ?string, expected: string, found: string} */
    public function toArray(): array
    {
        return ['check' => $this->check, 'entity' => $this->entity, 'student' => $this->student, 'expected' => $this->expected, 'found' => $this->found];
    }
}
