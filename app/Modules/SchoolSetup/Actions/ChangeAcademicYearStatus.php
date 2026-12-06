<?php

namespace App\Modules\SchoolSetup\Actions;

use App\Modules\SchoolSetup\Enums\AcademicYearStatus;
use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Platform\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Moves an academic year forward and chooses the school's current year (decision 81).
 * Several years may be active; exactly one active year is current, and it cannot be closed.
 */
final class ChangeAcademicYearStatus
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function activate(AcademicYear $year): AcademicYear
    {
        $this->expect($year, AcademicYearStatus::Planned, 'school_setup.year_not_planned');

        DB::transaction(function () use ($year) {
            $this->lock();
            $year->status = AcademicYearStatus::Active;
            // The first year a school opens is the one everyone works in.
            $year->is_current = ! AcademicYear::query()->where('is_current', true)->exists();
            $year->save();
        });

        $this->audit->record('school.academic_year_activated', $year, ['status' => 'planned'], ['status' => 'active', 'is_current' => $year->is_current ? 'yes' : 'no'], label: $year->name);

        return $year;
    }

    public function makeCurrent(AcademicYear $year): AcademicYear
    {
        $this->expect($year, AcademicYearStatus::Active, 'school_setup.year_not_active');
        if ($year->is_current) {
            return $year;
        }

        $previous = DB::transaction(function () use ($year) {
            $this->lock();
            $previous = AcademicYear::query()->where('is_current', true)->first();
            // One current year per school: the old one lets go first.
            $previous?->forceFill(['is_current' => false])->save();
            $year->forceFill(['is_current' => true])->save();

            return $previous;
        });

        $this->audit->record('school.academic_year_made_current', $year, ['current_year' => $previous?->name], ['current_year' => $year->name], label: $year->name);

        return $year;
    }

    public function close(AcademicYear $year): AcademicYear
    {
        $this->expect($year, AcademicYearStatus::Active, 'school_setup.year_not_active');
        if ($year->is_current) {
            throw ValidationException::withMessages(['year' => __('school_setup.year_close_current')]);
        }

        $year->forceFill(['status' => AcademicYearStatus::Closed])->save();
        $this->audit->record('school.academic_year_closed', $year, ['status' => 'active'], ['status' => 'closed'], label: $year->name);

        return $year;
    }

    private function expect(AcademicYear $year, AcademicYearStatus $status, string $message): void
    {
        if ($year->status !== $status) {
            throw ValidationException::withMessages(['year' => __($message, ['name' => $year->name])]);
        }
    }

    /** Two people choosing the current year at once take turns. */
    private function lock(): void
    {
        AcademicYear::query()->lockForUpdate()->get(['id']);
    }
}
