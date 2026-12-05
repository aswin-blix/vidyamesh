<?php

namespace App\Platform\Approvals;

/** A default step: the role (by template key) a new school starts with. */
final readonly class StepDefinition
{
    public function __construct(
        public string $role,
        public ?string $minAmount = null,
        public ?int $escalateAfterHours = null,
        public ?string $escalateTo = null,
    ) {}
}
