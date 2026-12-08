<?php

namespace App\Modules\Fees\Actions;

use App\Modules\Fees\Enums\FeeStructureStatus;
use App\Modules\Fees\FeesServiceProvider;
use App\Modules\Fees\Models\FeeHead;
use App\Modules\Fees\Models\FeeStructure;
use App\Modules\Fees\Models\FeeStructureItem;
use App\Modules\Fees\Plans\FeePlans;
use App\Modules\Fees\Structures\StructureGuard;
use App\Modules\SchoolSetup\Models\SchoolClass;
use App\Platform\Approvals\Approvals;
use App\Platform\Approvals\Models\ApprovalRequest;
use Brick\Math\BigDecimal;

/**
 * Asks the Principal to approve a draft structure, and approves it when they do (decision 112).
 * Approving a revision archives the structure it replaces.
 */
final class ApproveFeeStructure
{
    public function __construct(private readonly Approvals $approvals, private readonly FeePlans $plans) {}

    public function ask(FeeStructure $structure): ApprovalRequest
    {
        StructureGuard::editable($structure);
        StructureGuard::complete($structure);

        $items = $structure->items()->with('head')->get();
        $total = $items->reduce(fn (BigDecimal $sum, FeeStructureItem $i) => $sum->plus($i->amount), BigDecimal::zero())->toScale(2);
        $classes = SchoolClass::query()->whereIn('id', $structure->applies_to['classes'])->orderBy('level')->pluck('name')->implode(', ');
        $heads = $items->map(fn (FeeStructureItem $i) => $i->head)->unique('id')->map(fn (FeeHead $h) => $h->name)->implode(', ');

        $payload = ['year' => $structure->academicYear->name, 'classes' => $classes, 'heads' => $heads, 'amount' => (string) $total];
        if ($structure->replaces !== null) {
            $payload['replaces'] = $structure->replaces->name;
        }

        return $this->approvals->request(FeesServiceProvider::STRUCTURE_WORKFLOW, $structure,
            __('fees.approval_title', ['name' => $structure->name, 'year' => $structure->academicYear->name]), $payload);
    }

    /** Done when the Principal approves. */
    public function approve(FeeStructure $structure, int $userId): void
    {
        StructureGuard::complete($structure);
        $structure->forceFill(['status' => FeeStructureStatus::Approved, 'approved_by' => $userId, 'approved_at' => now()])->save();

        $replaced = $structure->replaces;
        if ($replaced !== null && $replaced->archived_at === null) {
            $replaced->forceFill(['archived_at' => now()])->save();
        }

        // Its students' fee plans, and those of the structure it replaces (decision 113).
        $this->plans->syncYear($structure->academicYear);
    }
}
