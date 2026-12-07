<?php

namespace App\Modules\Staff\Http\Controllers;

use App\Modules\Staff\Actions\SaveStaffList;
use App\Modules\Staff\Http\Requests\StaffListItemRequest;
use App\Modules\Staff\Models\Department;
use App\Modules\Staff\Models\Designation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Settings → Departments and designations (decision 100). `{list}` is departments or designations. */
class StaffListController
{
    public function index(string $list, SaveStaffList $lists): JsonResponse
    {
        $counts = SaveStaffList::counts($list);
        // Archived ones last, so they can be brought back.
        $items = SaveStaffList::LISTS[$list]::query()->get()->sortBy(fn (Department|Designation $i) => [$i->archived_at !== null, mb_strtolower($i->name)])->values();

        return response()->json([
            'data' => $items->map(fn (Department|Designation $i) => $this->item($i, $counts))->all(),
            'meta' => ['usual' => $lists->usual($list)],
        ]);
    }

    public function store(StaffListItemRequest $request, string $list, SaveStaffList $lists): JsonResponse
    {
        return response()->json(['data' => $this->item($lists->save($list, null, (string) $request->validated('name')), [])], 201);
    }

    public function update(StaffListItemRequest $request, string $list, string $item, SaveStaffList $lists): JsonResponse
    {
        return response()->json(['data' => $this->item($lists->save($list, $this->find($list, $item), (string) $request->validated('name')), SaveStaffList::counts($list))]);
    }

    public function archive(string $list, string $item, SaveStaffList $lists): JsonResponse
    {
        return response()->json(['data' => $this->item($lists->archive($list, $this->find($list, $item), true), SaveStaffList::counts($list))]);
    }

    public function restore(string $list, string $item, SaveStaffList $lists): JsonResponse
    {
        return response()->json(['data' => $this->item($lists->archive($list, $this->find($list, $item), false), SaveStaffList::counts($list))]);
    }

    public function usual(Request $request, string $list, SaveStaffList $lists): JsonResponse
    {
        $keys = $request->input('keys');
        if (! is_array($keys) || $keys === [] || array_filter($keys, fn ($k) => ! is_string($k)) !== []) {
            throw ValidationException::withMessages(['keys' => __('staff.lists.not_usual')]);
        }
        $added = $lists->addUsual($list, array_values($keys));

        return response()->json(['data' => array_map(fn ($i) => $this->item($i, []), $added), 'meta' => ['added' => count($added)]], 201);
    }

    private function find(string $list, string $ulid): Department|Designation
    {
        return SaveStaffList::LISTS[$list]::query()->where('ulid', $ulid)->firstOrFail();
    }

    /**
     * @param  array<int, int>  $counts
     * @return array<string, mixed>
     */
    private function item(Department|Designation $i, array $counts): array
    {
        return ['id' => $i->ulid, 'name' => $i->name, 'archived' => $i->archived_at !== null, 'staff' => $counts[$i->id] ?? 0];
    }
}
