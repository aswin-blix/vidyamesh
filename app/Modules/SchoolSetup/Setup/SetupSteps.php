<?php

namespace App\Modules\SchoolSetup\Setup;

use App\Modules\SchoolSetup\Branding;
use App\Modules\SchoolSetup\GoLive\LegalEntityReady;
use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Platform\Console\Implementation\Enums\ItemStatus;
use App\Platform\Tenancy\Models\School;

/**
 * The setup wizard's steps (decision 82), each worked out from the school's own data in its
 * context: what is required before the step can be marked done, and what is recommended.
 * The number series step (C6) joins with receipt numbers (Phase 4a); until then a school continues
 * its admission numbers on Settings → Number series (decision 90).
 */
final class SetupSteps
{
    /**
     * key => [checklist item, permissions needed to mark it, the status marking gives it].
     *
     * @var array<string, array{item: string, permissions: list<string>, marks: ItemStatus}>
     */
    private const STEPS = [
        'profile' => ['item' => 'profile_branding', 'permissions' => ['school.profile.edit'], 'marks' => ItemStatus::Done],
        'legal_entities' => ['item' => 'entities_banks', 'permissions' => ['school.profile.edit'], 'marks' => ItemStatus::Done],
        // Working days and holidays, also in C3, come with the school calendar (Phase 2).
        'academic_year' => ['item' => 'academic_year', 'permissions' => ['school.profile.edit', 'school.academic_year.manage'], 'marks' => ItemStatus::InProgress],
    ];

    public function __construct(private readonly LegalEntityReady $legalEntities) {}

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::STEPS);
    }

    /** @return array{item: string, permissions: list<string>, marks: ItemStatus} */
    public static function definition(string $key): array
    {
        return self::STEPS[$key] ?? abort(404);
    }

    /**
     * The parts of one step: required ones decide whether it can be marked done.
     *
     * @return array{required: array<string, bool>, recommended: array<string, bool>}
     */
    public function parts(string $key, School $school): array
    {
        return match ($key) {
            'profile' => $this->profile($school),
            'legal_entities' => ['required' => ['legal_entity_ready' => $this->legalEntities->passes()], 'recommended' => []],
            'academic_year' => $this->academicYear(),
            default => abort(404),
        };
    }

    public function ready(string $key, School $school): bool
    {
        return ! in_array(false, $this->parts($key, $school)['required'], true);
    }

    /** @return array{required: array<string, bool>, recommended: array<string, bool>} */
    private function profile(School $school): array
    {
        $branding = $school->branding;
        $has = fn (string $picture) => is_string($branding[$picture] ?? null);
        $filled = fn (?string $value) => $value !== null && trim($value) !== '';

        return [
            'required' => [
                'board' => $school->board !== null,
                'address' => $filled($school->address) && $filled($school->city) && $school->state_id !== null && $filled($school->pin_code),
                'phone' => $filled($school->phone),
                'logo' => $has('logo'),
            ],
            'recommended' => array_combine(
                array_diff(Branding::PICTURES, ['logo']),
                array_map($has, array_values(array_diff(Branding::PICTURES, ['logo']))),
            ),
        ];
    }

    /** @return array{required: array<string, bool>, recommended: array<string, bool>} */
    private function academicYear(): array
    {
        $current = AcademicYear::query()->withCount('terms')->where('is_current', true)->first();

        return [
            'required' => ['current_year' => $current !== null],
            'recommended' => ['terms' => $current !== null && $current->terms_count > 0],
        ];
    }
}
