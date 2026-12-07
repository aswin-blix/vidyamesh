<?php

namespace App\Modules\Staff\Support;

use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\Staff\Contracts\TeachingScope;
use App\Modules\Staff\Enums\AllocationKind;
use App\Modules\Staff\Enums\StaffStatus;
use App\Modules\Staff\Models\Staff;
use App\Modules\Staff\Models\TeachingAllocation;
use App\Platform\Access\ActiveMembership;
use App\Platform\Identity\Enums\MemberType;
use Illuminate\Database\Eloquent\Collection;

/** Staff's answer to TeachingScope (decision 103), worked out once a request. */
final class StaffTeachingScope implements TeachingScope
{
    /** @var Collection<int, TeachingAllocation>|null */
    private ?Collection $allocations = null;

    private bool $resolved = false;

    private ?int $staffId = null;

    public function __construct(private readonly ActiveMembership $active) {}

    public function staffId(): ?int
    {
        if (! $this->resolved) {
            $this->resolved = true;
            $membership = $this->active->get();
            if ($membership?->member_type === MemberType::Staff && $membership->member_id !== null) {
                $this->staffId = Staff::query()->whereKey($membership->member_id)->where('status', StaffStatus::Active->value)->value('id');
            }
        }

        return $this->staffId;
    }

    public function classTeacherSections(): array
    {
        return $this->ids(fn (TeachingAllocation $a) => $a->kind === AllocationKind::ClassTeacher ? $a->section_id : null);
    }

    public function sectionsTaught(): array
    {
        return $this->ids(fn (TeachingAllocation $a) => $a->section_id);
    }

    public function batchesTaught(): array
    {
        return $this->ids(fn (TeachingAllocation $a) => $a->batch_id);
    }

    /**
     * @param  callable(TeachingAllocation): ?int  $pick
     * @return list<int>
     */
    private function ids(callable $pick): array
    {
        $staff = $this->staffId();
        if ($staff === null) {
            return [];
        }
        $this->allocations ??= TeachingAllocation::query()->current()->where('staff_id', $staff)
            ->whereIn('academic_year_id', AcademicYear::query()->get()->reject(fn (AcademicYear $y) => $y->isClosed())->pluck('id'))->get();

        return array_values(array_unique(array_filter($this->allocations->map($pick)->all(), fn ($id) => $id !== null)));
    }
}
