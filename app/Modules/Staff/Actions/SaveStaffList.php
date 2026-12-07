<?php

namespace App\Modules\Staff\Actions;

use App\Modules\Staff\Models\Department;
use App\Modules\Staff\Models\Designation;
use App\Modules\Staff\Models\Staff;
use App\Modules\Staff\Support\UsualLists;
use App\Platform\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PDOException;

/**
 * The school's departments and designations (decision 100): added, renamed, archived and brought
 * back, never deleted; the usual ones ticked in one step. Every change is audited.
 */
final class SaveStaffList
{
    public const LISTS = ['departments' => Department::class, 'designations' => Designation::class];

    public function __construct(private readonly AuditLogger $audit) {}

    public function save(string $list, ?Model $item, string $name): Department|Designation
    {
        $model = self::LISTS[$list];
        $item = $item instanceof Department || $item instanceof Designation ? $item : new $model;
        if ($item->archived_at !== null) {
            throw ValidationException::withMessages(['name' => __('staff.lists.archived')]);
        }
        $this->assertFree($list, $name, $item->exists ? $item->id : null);
        $old = $item->exists ? $item->name : null;
        try {
            $item->fill(['name' => $name])->save();
        } catch (PDOException $e) {
            if (str_contains($e->getMessage(), "{$list}_name_unique")) {
                throw ValidationException::withMessages(['name' => __('staff.lists.taken', ['name' => $name])]);
            }
            throw $e;
        }
        $kind = rtrim($list, 's');
        if ($old === null) {
            $this->audit->record("staff.{$kind}_added", $item, null, ['name' => $name], label: $name);
        } elseif ($old !== $name) {
            $this->audit->record("staff.{$kind}_updated", $item, ['name' => $old], ['name' => $name], label: $name);
        }

        return $item;
    }

    /** Archived: no longer offered for new records; those who have it keep it. */
    public function archive(string $list, Department|Designation $item, bool $archive): Department|Designation
    {
        if (! $archive) {
            $this->assertFree($list, $item->name, $item->id);
        }
        $item->forceFill(['archived_at' => $archive ? now() : null])->save();
        $this->audit->record('staff.'.rtrim($list, 's').($archive ? '_archived' : '_restored'), $item, label: $item->name);

        return $item;
    }

    /**
     * The usual items, each marked if the school has one of that name already.
     *
     * @return list<array{key: string, label: string, taken: bool}>
     */
    public function usual(string $list): array
    {
        $have = $this->names($list);

        return array_map(fn (string $name) => ['key' => $name, 'label' => $name, 'taken' => in_array(mb_strtolower($name), $have, true)], UsualLists::of($list));
    }

    /**
     * Adds the ticked usual items the school does not have yet.
     *
     * @param  list<string>  $names
     * @return list<Department|Designation>
     */
    public function addUsual(string $list, array $names): array
    {
        $offered = UsualLists::of($list);
        if (array_diff($names, $offered) !== []) {
            throw ValidationException::withMessages(['keys' => __('staff.lists.not_usual')]);
        }
        $have = $this->names($list);

        return DB::transaction(fn () => array_values(array_map(
            fn (string $name) => $this->save($list, null, $name),
            array_filter($offered, fn (string $name) => in_array($name, $names, true) && ! in_array(mb_strtolower($name), $have, true)),
        )));
    }

    /**
     * How many working staff have each item, shown beside it.
     *
     * @return array<int, int> count by item ID
     */
    public static function counts(string $list): array
    {
        $column = $list === 'departments' ? 'department_id' : 'designation_id';

        return Staff::query()->working()->whereNotNull($column)->pluck($column)->countBy()->all();
    }

    /** @return list<string> lower-case names of the items not archived */
    private function names(string $list): array
    {
        return array_values(self::LISTS[$list]::query()->active()->pluck('name')->map(fn (string $n) => mb_strtolower($n))->all());
    }

    private function assertFree(string $list, string $name, ?int $except): void
    {
        $taken = self::LISTS[$list]::query()->active()->when($except !== null, fn ($q) => $q->whereKeyNot($except))->pluck('name')
            ->contains(fn (string $n) => mb_strtolower($n) === mb_strtolower($name));
        if ($taken) {
            throw ValidationException::withMessages(['name' => __('staff.lists.taken', ['name' => $name])]);
        }
    }
}
