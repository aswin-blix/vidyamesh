<?php

namespace App\Modules\SchoolSetup\Actions;

use App\Modules\SchoolSetup\Structure\StructureList;
use App\Platform\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use PDOException;

/**
 * Adds or changes an item of one of the school's structure lists, and logs what changed
 * (decision 85). An archived item is brought back before it is changed.
 */
final class SaveStructureItem
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data  validated by SaveStructureItemRequest
     */
    public function handle(StructureList $list, ?Model $item, array $data): Model
    {
        $adding = $item === null;
        $model = $list->model();
        $item ??= new $model;
        if ($item->getAttribute('archived_at') !== null) {
            throw ValidationException::withMessages(['item' => __('school_setup.structure.archived')]);
        }

        $attributes = $list->attributes($data, $item);
        $this->assertUnique($list, $item, $attributes);
        $old = $adding ? null : $list->present($item);

        try {
            $item->fill($attributes)->save();
        } catch (PDOException $e) {
            // Someone else saved the same name in the same moment: the database had the last word.
            foreach ($list->unique() as $column) {
                if (str_contains($e->getMessage(), "_{$column}_unique")) {
                    throw ValidationException::withMessages([$column => __("school_setup.structure.taken.{$column}", ['value' => $attributes[$column]])]);
                }
            }
            throw $e;
        }

        $item->refresh();
        $new = $list->present($item);
        $label = (string) $item->getAttribute('name');
        if ($adding) {
            $this->audit->record("school.{$list->auditName()}_added", $item, null, array_filter($new, fn ($v) => $v !== null), label: $label);
        } elseif ($changed = array_keys(array_diff_assoc(array_map('strval', $new), array_map('strval', (array) $old)))) {
            $this->audit->record("school.{$list->auditName()}_updated", $item,
                array_intersect_key((array) $old, array_flip($changed)), array_intersect_key($new, array_flip($changed)), label: $label);
        }

        return $item;
    }

    /**
     * Names (and a class's code) are unique among the items not archived, ignoring case.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function assertUnique(StructureList $list, Model $item, array $attributes): void
    {
        $others = $list->model()::query()->whereNull('archived_at')->when($item->exists, fn ($q) => $q->whereKeyNot($item->getKey()))->get();
        foreach ($list->unique() as $column) {
            $value = mb_strtolower((string) ($attributes[$column] ?? ''));
            if ($value === '') {
                // An optional code left empty clashes with nothing.
                continue;
            }
            if ($others->contains(fn (Model $o) => mb_strtolower((string) $o->getAttribute($column)) === $value)) {
                throw ValidationException::withMessages([$column => __("school_setup.structure.taken.{$column}", ['value' => $attributes[$column]])]);
            }
        }
    }
}
