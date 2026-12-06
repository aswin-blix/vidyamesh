<?php

namespace App\Modules\Guardians\Http\Controllers;

use App\Modules\Guardians\Actions\SaveGuardian;
use App\Modules\Guardians\Http\Requests\GuardianRequest;
use App\Modules\Guardians\Models\Guardian;
use App\Modules\Guardians\Models\GuardianLink;
use App\Modules\Guardians\Support\Family;
use App\Modules\Guardians\Support\MobileNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The school's guardians (decision 94): the list, matching by mobile number, and a guardian's
 * page, which is the family view.
 */
class GuardianController
{
    /** Guardians with a child at this school, by name; `?search=` a name or a mobile number. 50 a page. */
    public function index(Request $request, Family $family): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $mobile = MobileNumber::normalize($search);
        $query = Guardian::query()
            ->whereHas('links', fn ($q) => $q->whereNull('ended_at'))
            ->when($search !== '', function ($q) use ($search, $mobile) {
                $escaped = addcslashes($search, '%_\\');
                $q->where(fn ($q) => $q->whereLike('full_name', "%{$escaped}%")->orWhereLike('name_local', "%{$escaped}%")
                    ->when($mobile !== null, fn ($q) => $q->orWhere('mobile', $mobile)->orWhere('alt_mobile', $mobile)));
            })
            ->with(['links' => fn ($q) => $q->whereNull('ended_at')->with('student.enrollments.academicYear', 'student.enrollments.section.schoolClass', 'student.enrollments.section.stream')])
            ->orderBy('full_name');
        $page = $query->paginate(50);

        return response()->json([
            'data' => collect($page->items())->map(fn (Guardian $g) => [
                'id' => $g->ulid, 'full_name' => $g->full_name, 'name_local' => $g->name_local, 'mobile' => $g->mobile,
                'children' => $g->links->map(fn (GuardianLink $l) => [...$family->child($l->student), 'relation' => $l->relation->value])->values()->all(),
            ])->all(),
            'meta' => ['total' => $page->total(), 'page' => $page->currentPage()],
        ]);
    }

    /** The organization's guardians with this mobile number, for adding one to a student. */
    public function matches(Request $request, Family $family): JsonResponse
    {
        $mobile = MobileNumber::normalize((string) $request->query('mobile', ''));
        if ($mobile === null) {
            throw ValidationException::withMessages(['mobile' => __('guardians.mobile_invalid')]);
        }
        $found = Guardian::query()->where(fn ($q) => $q->where('mobile', $mobile)->orWhere('alt_mobile', $mobile))
            ->with(['links' => fn ($q) => $q->whereNull('ended_at')->with('student.enrollments.academicYear', 'student.enrollments.section.schoolClass', 'student.enrollments.section.stream')])
            ->orderBy('full_name')->limit(10)->get();

        return response()->json([
            'data' => $found->map(fn (Guardian $g) => [
                ...$family->guardian($g),
                // Only this school's children: the links of other campuses are theirs.
                'children' => $g->links->map(fn (GuardianLink $l) => [...$family->child($l->student), 'relation' => $l->relation->value])->values()->all(),
            ])->all(),
            'meta' => ['mobile' => $mobile],
        ]);
    }

    public function show(string $guardian, Family $family): JsonResponse
    {
        return response()->json(['data' => $family->ofGuardian($this->find($guardian))]);
    }

    public function update(GuardianRequest $request, string $guardian, SaveGuardian $save, Family $family): JsonResponse
    {
        $saved = $save->update($this->find($guardian), $request->validated());

        return response()->json(['data' => $family->ofGuardian($saved)]);
    }

    private function find(string $ulid): Guardian
    {
        return Guardian::query()->where('ulid', $ulid)->firstOrFail();
    }
}
