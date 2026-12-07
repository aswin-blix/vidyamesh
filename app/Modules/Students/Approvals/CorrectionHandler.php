<?php

namespace App\Modules\Students\Approvals;

use App\Modules\Students\Models\StudentCorrection;
use App\Platform\Approvals\Contracts\ApprovalHandler;
use App\Platform\Approvals\Models\ApprovalRequest;
use App\Platform\Audit\AuditLogger;
use LogicException;

/**
 * Applies a correction to a student's name, date of birth or category once the Principal approves
 * it (decision 98). The student's own audit log records the change, by the person who approved,
 * with the correction's reason, which the Admission and Withdrawal Register prints (decision 109).
 */
final class CorrectionHandler implements ApprovalHandler
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function approved(ApprovalRequest $request): void
    {
        $correction = $this->correction($request);
        $student = $correction->student;
        foreach ($correction->changes as $field => $change) {
            $student->setAttribute($field, $change['to']);
        }
        $this->audit->because($correction->reason, fn () => $student->save());
        $correction->forceFill(['status' => 'approved', 'decided_at' => now()])->save();
    }

    public function rejected(ApprovalRequest $request): void
    {
        $this->correction($request)->forceFill(['status' => $request->status->value, 'decided_at' => now()])->save();
    }

    private function correction(ApprovalRequest $request): StudentCorrection
    {
        $subject = $request->subject;
        if (! $subject instanceof StudentCorrection) {
            throw new LogicException('A student correction request is about a correction.');
        }

        return $subject;
    }
}
