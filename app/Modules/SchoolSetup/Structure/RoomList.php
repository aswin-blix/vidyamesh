<?php

namespace App\Modules\SchoolSetup\Structure;

use App\Modules\SchoolSetup\Enums\RoomKind;
use App\Modules\SchoolSetup\Models\Room;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use LogicException;

final class RoomList extends StructureList
{
    public function key(): string
    {
        return 'rooms';
    }

    public function auditName(): string
    {
        return 'room';
    }

    public function model(): string
    {
        return Room::class;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:50'],
            'kind' => ['required', Rule::enum(RoomKind::class)],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:2000'],
        ];
    }

    public function attributes(array $data, Model $item): array
    {
        $item instanceof Room || throw new LogicException('Not a Room.');

        return ['name' => $data['name'], 'kind' => $data['kind'], 'capacity' => $data['capacity'] ?? null];
    }

    public function present(Model $item): array
    {
        $item instanceof Room || throw new LogicException('Not a Room.');

        return ['name' => $item->name, 'kind' => $item->kind->value, 'capacity' => $item->capacity];
    }

    public function inUse(Model $item): ?string
    {
        $item instanceof Room || throw new LogicException('Not a Room.');

        return StructureUse::reason('room_id', $item->id);
    }
}
