<?php

namespace App\Modules\SchoolSetup\Structure;

use App\Modules\SchoolSetup\Enums\ClassStage;
use App\Modules\SchoolSetup\Models\SchoolClass;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * The classes the school offers (decision 85), in order of level. Each may name the class its
 * students are promoted to; the last class names none.
 */
final class ClassList extends StructureList
{
    public function key(): string
    {
        return 'classes';
    }

    public function auditName(): string
    {
        return 'class';
    }

    public function model(): string
    {
        return SchoolClass::class;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:50'],
            'code' => ['required', 'string', 'max:10'],
            'stage' => ['required', Rule::enum(ClassStage::class)],
            'level' => ['required', 'integer', 'between:-5,12'],
            'next_class_id' => ['nullable', 'string', 'ulid'],
        ];
    }

    public function unique(): array
    {
        return ['name', 'code'];
    }

    public function attributes(array $data, Model $item): array
    {
        $item instanceof SchoolClass || throw new LogicException('Not a SchoolClass.');
        $next = null;
        if (! empty($data['next_class_id'])) {
            $next = SchoolClass::query()->active()->where('ulid', $data['next_class_id'])->first();
            if ($next === null || $next->is($item)) {
                throw ValidationException::withMessages(['next_class_id' => __('school_setup.structure.next_class_invalid')]);
            }
        }

        return ['name' => $data['name'], 'code' => $data['code'], 'stage' => $data['stage'], 'level' => (int) $data['level'], 'next_class_id' => $next?->id];
    }

    public function present(Model $item): array
    {
        $item instanceof SchoolClass || throw new LogicException('Not a SchoolClass.');

        return [
            'name' => $item->name,
            'code' => $item->code,
            'stage' => $item->stage->value,
            'level' => $item->level,
            'next_class_id' => $item->nextClass?->ulid,
            'next_class_name' => $item->nextClass?->name,
        ];
    }

    public function inUse(Model $item): ?string
    {
        $item instanceof SchoolClass || throw new LogicException('Not a SchoolClass.');
        $earlier = SchoolClass::query()->active()->where('next_class_id', $item->id)->orderBy('level')->first();

        if ($earlier !== null) {
            return (string) __('school_setup.structure.class_promotes_here', ['class' => $earlier->name]);
        }

        return StructureUse::reason('school_class_id', $item->id);
    }

    public function sort(Collection $items): Collection
    {
        return $items->sortBy([['level', 'asc'], fn (Model $a, Model $b) => strnatcasecmp((string) $a->getAttribute('name'), (string) $b->getAttribute('name'))])->values();
    }

    public function with(): array
    {
        return ['nextClass'];
    }
}
