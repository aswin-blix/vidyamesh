<?php

namespace App\Modules\SchoolSetup\Structure;

use App\Modules\SchoolSetup\Models\Shift;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use LogicException;

final class ShiftList extends StructureList
{
    public function key(): string
    {
        return 'shifts';
    }

    public function auditName(): string
    {
        return 'shift';
    }

    public function model(): string
    {
        return Shift::class;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:50'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'after:starts_at'],
            'attendance_cutoff_at' => ['nullable', 'date_format:H:i', 'after_or_equal:starts_at', 'before_or_equal:ends_at'],
        ];
    }

    public function attributes(array $data, Model $item): array
    {
        $item instanceof Shift || throw new LogicException('Not a Shift.');

        return [
            'name' => $data['name'],
            'starts_at' => $data['starts_at'],
            'ends_at' => $data['ends_at'],
            'attendance_cutoff_at' => $data['attendance_cutoff_at'] ?? null,
        ];
    }

    public function present(Model $item): array
    {
        $item instanceof Shift || throw new LogicException('Not a Shift.');
        $time = fn (?string $t) => $t === null ? null : substr($t, 0, 5);

        return ['name' => $item->name, 'starts_at' => $time($item->starts_at), 'ends_at' => $time($item->ends_at), 'attendance_cutoff_at' => $time($item->attendance_cutoff_at)];
    }

    public function sort(Collection $items): Collection
    {
        return $items->sortBy([['starts_at', 'asc'], fn (Model $a, Model $b) => strnatcasecmp((string) $a->getAttribute('name'), (string) $b->getAttribute('name'))])->values();
    }

    public function inUse(Model $item): ?string
    {
        $item instanceof Shift || throw new LogicException('Not a Shift.');

        return StructureUse::reason('shift_id', $item->id);
    }
}
