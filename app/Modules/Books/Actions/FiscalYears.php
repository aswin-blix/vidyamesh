<?php

namespace App\Modules\Books\Actions;

use App\Modules\Books\Models\FiscalPeriod;
use App\Modules\Books\Models\FiscalYear;
use App\Modules\SchoolSetup\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A legal entity's fiscal years (decision 110): April to March, as Indian books are kept, each
 * with its twelve months as periods. A new year follows the last one without a gap.
 */
final class FiscalYears
{
    /** The 1 April that starts the fiscal year holding this day. */
    public static function startOfYear(CarbonImmutable $day): CarbonImmutable
    {
        $april = $day->setDate($day->year, 4, 1)->startOfDay();

        return $day->lessThan($april) ? $april->subYear() : $april;
    }

    /** The year starting on 1 April of this date, with its months. */
    public function add(LegalEntity $entity, CarbonImmutable $starts): FiscalYear
    {
        $ends = $starts->addYear()->subDay();

        return DB::transaction(function () use ($entity, $starts, $ends) {
            $year = FiscalYear::query()->create([
                'legal_entity_id' => $entity->id,
                'name' => $starts->format('Y').'-'.$ends->format('y'),
                'starts_on' => $starts->toDateString(),
                'ends_on' => $ends->toDateString(),
            ]);
            for ($month = $starts; $month->lessThanOrEqualTo($ends); $month = $month->addMonthNoOverflow()) {
                FiscalPeriod::query()->create([
                    'legal_entity_id' => $entity->id, 'fiscal_year_id' => $year->id, 'name' => $month->format('M Y'),
                    'starts_on' => $month->toDateString(), 'ends_on' => $month->endOfMonth()->toDateString(),
                ]);
            }

            return $year;
        });
    }

    /** The year after the entity's last one. */
    public function addNext(LegalEntity $entity): FiscalYear
    {
        $last = FiscalYear::query()->where('legal_entity_id', $entity->id)->orderByDesc('starts_on')->first()
            ?? throw ValidationException::withMessages(['entity' => __('accounting.not_set_up', ['name' => $entity->name])]);
        $next = $last->ends_on->addDay();
        // One year ahead at most: the books are not opened years in advance.
        if ($next->greaterThan(CarbonImmutable::now('Asia/Kolkata')->addYear())) {
            throw ValidationException::withMessages(['entity' => __('accounting.year_too_early', ['year' => $last->name])]);
        }

        return $this->add($entity, $next);
    }
}
