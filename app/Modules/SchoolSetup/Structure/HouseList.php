<?php

namespace App\Modules\SchoolSetup\Structure;

use App\Modules\SchoolSetup\Models\House;
use Illuminate\Database\Eloquent\Model;
use LogicException;

final class HouseList extends StructureList
{
    public function key(): string
    {
        return 'houses';
    }

    public function auditName(): string
    {
        return 'house';
    }

    public function model(): string
    {
        return House::class;
    }

    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:50'], 'colour' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/']];
    }

    public function attributes(array $data, Model $item): array
    {
        $item instanceof House || throw new LogicException('Not a House.');

        return ['name' => $data['name'], 'colour' => strtolower((string) $data['colour'])];
    }

    public function present(Model $item): array
    {
        $item instanceof House || throw new LogicException('Not a House.');

        return ['name' => $item->name, 'colour' => $item->colour];
    }
}
