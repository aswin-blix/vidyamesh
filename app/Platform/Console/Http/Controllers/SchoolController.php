<?php

namespace App\Platform\Console\Http\Controllers;

use App\Platform\Audit\AuditLogger;
use App\Platform\Console\Actions\ProvisionSchool;
use App\Platform\Console\Http\Requests\SaveSchoolRequest;
use App\Platform\Console\Subscriptions\OrganizationPlan;
use App\Platform\Tenancy\DomainResolver;
use App\Platform\Tenancy\Enums\SchoolStatus;
use App\Platform\Tenancy\Exceptions\SlugNotAllowed;
use App\Platform\Tenancy\Models\School;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/** A school in an organization: adding one, and correcting its name and registration numbers. */
class SchoolController
{
    private const FIELDS = ['name', 'name_local', 'affiliation_no', 'udise_code'];

    public function __construct(private readonly AuditLogger $audit) {}

    public function store(SaveSchoolRequest $request, string $organization, ProvisionSchool $provision, OrganizationPlan $plans): JsonResponse
    {
        $parent = OrganizationController::find($organization);

        // The plan's school limit covers the organization; closed schools do not count (decision 73).
        $limit = $plans->snapshot($parent)->limit('schools');
        if ($limit !== null && $plans->schoolsInUse($parent) >= $limit) {
            throw ValidationException::withMessages(['name' => trans_choice('console.schools_limit', $limit, ['limit' => $limit])]);
        }

        /** @var array{name: string, slug: string, name_local?: ?string, affiliation_no?: ?string, udise_code?: ?string} $data */
        $data = $request->validated();

        try {
            $school = $provision->handle($parent, $data['name'], strtolower($data['slug']), array_intersect_key($data, array_flip(['name_local', 'affiliation_no', 'udise_code'])), SchoolStatus::Setup);
        } catch (SlugNotAllowed $e) {
            throw ValidationException::withMessages(['slug' => str_contains($e->getMessage(), 'already in use') ? __('console.slug_taken') : __('console.slug_invalid')]);
        }

        $this->audit->record('school.created', $school, null, ['name' => $school->name, 'slug' => $school->slug, 'organization' => $parent->slug], label: $school->name);

        return response()->json(['data' => self::present($school)], 201);
    }

    public function update(SaveSchoolRequest $request, string $school, DomainResolver $resolver): JsonResponse
    {
        $row = School::on('platform')->where('ulid', $school)->firstOrFail();
        $old = array_intersect_key($row->attributesToArray(), array_flip(self::FIELDS));

        $row->forceFill(array_intersect_key($request->validated(), array_flip(self::FIELDS)))->save();
        $new = array_intersect_key($row->attributesToArray(), array_flip(self::FIELDS));
        $changed = array_keys(array_diff_assoc(array_map('strval', $new), array_map('strval', $old)));

        if ($changed !== []) {
            $this->audit->record('school.updated', $row, array_intersect_key($old, array_flip($changed)), array_intersect_key($new, array_flip($changed)), label: $row->name);
            $resolver->forgetOrganization($row->organization_id);
        }

        return response()->json(['data' => self::present($row)]);
    }

    /** @return array<string, mixed> */
    public static function present(School $school): array
    {
        return [
            'id' => $school->ulid,
            'name' => $school->name,
            'name_local' => $school->name_local,
            'slug' => $school->slug,
            'affiliation_no' => $school->affiliation_no,
            'udise_code' => $school->udise_code,
            'status' => $school->status->value,
            'go_live_on' => $school->go_live_on?->toDateString(),
        ];
    }
}
