<?php

namespace App\Modules\SchoolSetup\Structure;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * One of the school's own lists for its academic structure (decision 85): what an item holds,
 * how it is checked and shown, and what stops it being archived. The controller and the
 * actions are shared; each list says only what is particular to it. Each list checks that it
 * was given its own kind of record.
 */
abstract class StructureList
{
    /** The list's key in the address: /structure/{key}. */
    abstract public function key(): string;

    /** The record's name in audit events: school.{name}_added and so on. */
    abstract public function auditName(): string;

    /** @return class-string<Model> */
    abstract public function model(): string;

    /** @return array<string, mixed> Laravel rules for adding or changing an item */
    abstract public function rules(): array;

    /**
     * The columns to save, from validated input. May throw a ValidationException.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    abstract public function attributes(array $data, Model $item): array;

    /**
     * How the item is shown, without its public ID and archived date (the controller adds those).
     * Also what the audit log compares.
     *
     * @return array<string, scalar|null>
     */
    abstract public function present(Model $item): array;

    /** @return list<string> columns unique among the items not archived, ignoring case */
    public function unique(): array
    {
        return ['name'];
    }

    /** Why the item cannot be archived now, or null. */
    public function inUse(Model $item): ?string
    {
        return null;
    }

    /**
     * The order the screen shows: by name, ignoring case, with numbers in natural order
     * (Room 2 before Room 10). Lists are short, so this is done here rather than in SQL.
     *
     * @param  Collection<int, Model>  $items
     * @return Collection<int, Model>
     */
    public function sort(Collection $items): Collection
    {
        return $items->sortBy(fn (Model $item) => (string) $item->getAttribute('name'), SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /** @return list<string> relations to load with every item */
    public function with(): array
    {
        return [];
    }

    /** @return Builder<Model> */
    public function query(): Builder
    {
        return $this->model()::query()->with($this->with());
    }
}
