<?php

namespace App\Platform\Approvals;

use App\Platform\Approvals\Contracts\ApprovalHandler;

/**
 * An action that needs a second person, declared by its module with Approvals::define().
 * Each school starts with these steps and can change them.
 */
final readonly class WorkflowDefinition
{
    /**
     * @param  string  $label  translation key of the action's name
     * @param  class-string<ApprovalHandler>  $handler
     * @param  list<StepDefinition>  $steps
     * @param  ?string  $minAmount  below this, requests are approved at once (and recorded)
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $handler,
        public array $steps,
        public ?string $minAmount = null,
    ) {}
}
