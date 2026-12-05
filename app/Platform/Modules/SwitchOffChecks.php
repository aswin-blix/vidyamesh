<?php

namespace App\Platform\Modules;

use App\Platform\Approvals\Approvals;
use App\Platform\Approvals\Enums\RequestStatus;
use App\Platform\Approvals\Models\ApprovalRequest;
use App\Platform\Modules\Contracts\SwitchOffCheck;

/**
 * Everything that stands in the way of switching a module off in the current school
 * (decision 80; docs/architecture/11, Section 14.6). The platform adds what it can see for
 * every module, such as approvals still waiting; each module adds its own checks.
 */
final class SwitchOffChecks
{
    /** @var array<string, list<class-string<SwitchOffCheck>>> by module */
    private static array $checks = [];

    /** @param  class-string<SwitchOffCheck>  $class */
    public static function define(string $module, string $class): void
    {
        if (! in_array($class, self::$checks[$module] ?? [], true)) {
            self::$checks[$module][] = $class;
        }
    }

    /**
     * @return array{blocks: list<SwitchOffFinding>, warnings: list<SwitchOffFinding>}
     */
    public function review(string $module): array
    {
        $blocks = [];
        $warnings = [];

        $waiting = $this->waitingApprovals($module);
        if ($waiting > 0) {
            $blocks[] = new SwitchOffFinding('modules.findings.approvals_waiting', $waiting, '/approvals?box=all');
        }

        foreach (self::$checks[$module] ?? [] as $class) {
            /** @var SwitchOffCheck $check */
            $check = app($class);
            $blocks = [...$blocks, ...$check->blocks()];
            $warnings = [...$warnings, ...$check->warnings()];
        }

        return ['blocks' => $blocks, 'warnings' => $warnings];
    }

    /** Requests of the module's workflows that nobody has decided yet. */
    private function waitingApprovals(string $module): int
    {
        $keys = array_keys(array_filter(Ownership::owned(Approvals::KIND), fn (string $owner) => $owner === $module));

        return $keys === [] ? 0 : ApprovalRequest::query()->where('status', RequestStatus::Pending->value)->whereIn('workflow_key', $keys)->count();
    }
}
