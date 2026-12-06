<?php

namespace App\Modules\SchoolSetup\Http\Controllers;

use App\Modules\SchoolSetup\Actions\AddClassPresets;
use App\Modules\SchoolSetup\Actions\AddNumberedRooms;
use App\Modules\SchoolSetup\Actions\AddUsualItems;
use App\Modules\SchoolSetup\Actions\ArchiveStructureItem;
use App\Modules\SchoolSetup\Actions\SaveStructureItem;
use App\Modules\SchoolSetup\Http\Requests\AddClassPresetsRequest;
use App\Modules\SchoolSetup\Http\Requests\AddNumberedRoomsRequest;
use App\Modules\SchoolSetup\Http\Requests\AddUsualItemsRequest;
use App\Modules\SchoolSetup\Http\Requests\SaveStructureItemRequest;
use App\Modules\SchoolSetup\Models\SchoolClass;
use App\Modules\SchoolSetup\Structure\ClassList;
use App\Modules\SchoolSetup\Structure\ClassPresets;
use App\Modules\SchoolSetup\Structure\RoomList;
use App\Modules\SchoolSetup\Structure\StructureList;
use App\Modules\SchoolSetup\Structure\StructureLists;
use App\Modules\SchoolSetup\Structure\UsualItems;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;

/**
 * The school's structure lists (decision 85): classes, streams, shifts, houses and rooms.
 * Archived items are listed too, marked, so they can be brought back.
 */
class StructureController
{
    public function index(string $list, AddUsualItems $usual): JsonResponse
    {
        $definition = StructureLists::get($list);
        $items = $definition->sort($definition->query()->get());
        $meta = match (true) {
            $definition instanceof ClassList => ['presets' => array_map(fn (array $p) => ['code' => $p['code'], 'name' => $p['name']], ClassPresets::all())],
            in_array($list, UsualItems::lists(), true) => ['usual' => $usual->offer($definition)],
            default => (object) [],
        };

        return response()->json(['data' => $items->map(fn (Model $i) => $this->item($definition, $i))->all(), 'meta' => $meta]);
    }

    public function store(SaveStructureItemRequest $request, string $list, SaveStructureItem $save): JsonResponse
    {
        $definition = StructureLists::get($list);

        return response()->json(['data' => $this->item($definition, $save->handle($definition, null, $request->validated()))], 201);
    }

    public function update(SaveStructureItemRequest $request, string $list, string $item, SaveStructureItem $save): JsonResponse
    {
        $definition = StructureLists::get($list);

        return response()->json(['data' => $this->item($definition, $save->handle($definition, $this->find($definition, $item), $request->validated()))]);
    }

    public function archive(string $list, string $item, ArchiveStructureItem $archive): JsonResponse
    {
        $definition = StructureLists::get($list);

        return response()->json(['data' => $this->item($definition, $archive->archive($definition, $this->find($definition, $item)))]);
    }

    public function restore(string $list, string $item, ArchiveStructureItem $archive): JsonResponse
    {
        $definition = StructureLists::get($list);

        return response()->json(['data' => $this->item($definition, $archive->restore($definition, $this->find($definition, $item)))]);
    }

    public function presets(AddClassPresetsRequest $request, AddClassPresets $add): JsonResponse
    {
        $added = $add->handle((string) $request->validated('from'), (string) $request->validated('to'));
        $list = new ClassList;

        return response()->json(['data' => array_map(fn (SchoolClass $c) => $this->item($list, $c->load('nextClass')), $added)], 201);
    }

    /**
     * The usual streams, shifts, houses or subjects the school ticked (decision 91). `data` holds
     * the items added, then those given a board code; `meta` counts each.
     */
    public function usual(AddUsualItemsRequest $request, string $list, AddUsualItems $add): JsonResponse
    {
        $definition = StructureLists::get($list);
        $done = $add->handle($definition, (string) $request->validated('set'), array_values(array_map('strval', (array) $request->validated('keys'))));

        return response()->json([
            'data' => array_map(fn (Model $i) => $this->item($definition, $i), [...$done['added'], ...$done['filled']]),
            'meta' => ['added' => count($done['added']), 'filled' => count($done['filled'])],
        ], 201);
    }

    /** A numbered run of rooms (decision 91). */
    public function numberedRooms(AddNumberedRoomsRequest $request, AddNumberedRooms $add): JsonResponse
    {
        $data = $request->validated();
        $capacity = $data['capacity'] ?? null;
        $added = $add->handle((string) $data['pattern'], (int) $data['from'], (int) $data['to'], (string) $data['kind'], $capacity === null ? null : (int) $capacity);
        $list = new RoomList;

        return response()->json(['data' => array_map(fn (Model $r) => $this->item($list, $r), $added)], 201);
    }

    private function find(StructureList $list, string $ulid): Model
    {
        return $list->query()->where('ulid', $ulid)->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    private function item(StructureList $list, Model $item): array
    {
        return ['id' => $item->getAttribute('ulid'), ...$list->present($item), 'archived' => $item->getAttribute('archived_at') !== null];
    }
}
