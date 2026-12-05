<?php

namespace App\Modules\SchoolSetup\Http\Controllers;

use App\Modules\SchoolSetup\Actions\UpdateBranding;
use App\Modules\SchoolSetup\Actions\UpdateSchoolProfile;
use App\Modules\SchoolSetup\Branding;
use App\Modules\SchoolSetup\Http\Requests\UpdateBrandingRequest;
use App\Modules\SchoolSetup\Http\Requests\UpdateSchoolProfileRequest;
use App\Platform\Tenancy\Enums\Board;
use App\Platform\Tenancy\Models\School;
use App\Platform\Tenancy\Models\State;
use Illuminate\Http\JsonResponse;

/** The school's own profile and branding (decision 78). Always the school of this address. */
class SchoolProfileController
{
    public function __construct(private readonly Branding $branding) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->present($this->school()), 'meta' => [
            'boards' => array_map(fn (Board $b) => $b->value, Board::cases()),
            'states' => State::query()->orderBy('name')->get(['gst_code', 'name'])->map(fn (State $s) => ['code' => $s->gst_code, 'name' => $s->name])->all(),
        ]]);
    }

    public function update(UpdateSchoolProfileRequest $request, UpdateSchoolProfile $update): JsonResponse
    {
        return response()->json(['data' => $this->present($update->handle($this->school(), $request->validated()))]);
    }

    public function branding(UpdateBrandingRequest $request, UpdateBranding $update): JsonResponse
    {
        /** @var array{logo?: ?string, letterhead?: ?string, signature?: ?string, stamp?: ?string, accent?: ?string} $data */
        $data = $request->validated();
        $school = $update->handle($this->school(), $data, (int) $request->user()?->getAuthIdentifier());

        return response()->json(['data' => $this->present($school)]);
    }

    private function school(): School
    {
        return School::query()->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function present(School $school): array
    {
        $school->load('state');

        return [
            'id' => $school->ulid,
            'name' => $school->name,
            'name_local' => $school->name_local,
            'board' => $school->board?->value,
            'institution_type' => $school->institution_type,
            'medium' => $school->medium,
            'affiliation_no' => $school->affiliation_no,
            'udise_code' => $school->udise_code,
            'address' => $school->address,
            'city' => $school->city,
            'state' => $school->state === null ? null : ['code' => $school->state->gst_code, 'name' => $school->state->name],
            'pin_code' => $school->pin_code,
            'phone' => $school->phone,
            'email' => $school->email,
            'slug' => $school->slug,
            'web_address' => $school->slug.'.'.config('tenancy.base_domain'),
            'status' => $school->status->value,
            'branding' => $this->branding->present($school),
        ];
    }
}
