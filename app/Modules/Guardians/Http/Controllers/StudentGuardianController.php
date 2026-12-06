<?php

namespace App\Modules\Guardians\Http\Controllers;

use App\Modules\Guardians\Actions\LinkGuardian;
use App\Modules\Guardians\Actions\SaveGuardian;
use App\Modules\Guardians\Actions\SavePickupPerson;
use App\Modules\Guardians\Http\Requests\AddGuardianRequest;
use App\Modules\Guardians\Http\Requests\EndLinkRequest;
use App\Modules\Guardians\Http\Requests\LinkRequest;
use App\Modules\Guardians\Http\Requests\PickupPersonRequest;
use App\Modules\Guardians\Models\Guardian;
use App\Modules\Guardians\Models\GuardianLink;
use App\Modules\Guardians\Models\PickupPerson;
use App\Modules\Guardians\Support\Family;
use App\Modules\Students\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** A student's guardians, pickup persons and brothers and sisters (decisions 94, 95): adding, changing and ending links; adding, changing and removing pickup persons. */
class StudentGuardianController
{
    public function show(string $student, Family $family): JsonResponse
    {
        return response()->json(['data' => $family->ofStudent($this->student($student))]);
    }

    public function store(AddGuardianRequest $request, string $student, SaveGuardian $save, LinkGuardian $links, Family $family): JsonResponse
    {
        $found = $this->student($student);
        $data = $request->validated();
        DB::transaction(function () use ($data, $found, $save, $links) {
            $guardian = isset($data['guardian'])
                ? (Guardian::query()->where('ulid', $data['guardian'])->first() ?? throw ValidationException::withMessages(['guardian' => __('guardians.guardian_unknown')]))
                : $save->create((array) $data['new']);
            $links->link($found, $guardian, $data);
        });

        return response()->json(['data' => $family->ofStudent($found)], 201);
    }

    public function updateLink(LinkRequest $request, string $link, LinkGuardian $links, Family $family): JsonResponse
    {
        $found = $this->link($link);
        $links->update($found, $request->validated());

        return response()->json(['data' => $family->ofStudent($found->student)]);
    }

    public function endLink(EndLinkRequest $request, string $link, LinkGuardian $links, Family $family): JsonResponse
    {
        $found = $this->link($link);
        $links->end($found, (string) $request->validated('reason'), (int) $request->user()?->getAuthIdentifier());

        return response()->json(['data' => $family->ofStudent($found->student)]);
    }

    public function addPickup(PickupPersonRequest $request, string $student, SavePickupPerson $save, Family $family): JsonResponse
    {
        $found = $this->student($student);
        $save->add($found, $request->validated(), $this->userId($request));

        return response()->json(['data' => $family->ofStudent($found)], 201);
    }

    public function updatePickup(PickupPersonRequest $request, string $person, SavePickupPerson $save, Family $family): JsonResponse
    {
        $found = $this->pickupPerson($person);
        $save->update($found, $request->validated(), $this->userId($request));

        return response()->json(['data' => $family->ofStudent($found->student)]);
    }

    public function removePickup(EndLinkRequest $request, string $person, SavePickupPerson $save, Family $family): JsonResponse
    {
        $found = $this->pickupPerson($person);
        $save->remove($found, (string) $request->validated('reason'), $this->userId($request));

        return response()->json(['data' => $family->ofStudent($found->student)]);
    }

    private function userId(Request $request): int
    {
        return (int) $request->user()?->getAuthIdentifier();
    }

    private function pickupPerson(string $ulid): PickupPerson
    {
        return PickupPerson::query()->with('student')->where('ulid', $ulid)->firstOrFail();
    }

    private function student(string $ulid): Student
    {
        return Student::query()->where('ulid', $ulid)->firstOrFail();
    }

    private function link(string $ulid): GuardianLink
    {
        return GuardianLink::query()->with('student')->where('ulid', $ulid)->firstOrFail();
    }
}
