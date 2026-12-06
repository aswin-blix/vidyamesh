<?php

namespace App\Modules\SchoolSetup\Actions;

use App\Modules\SchoolSetup\Structure\StructureList;
use App\Modules\SchoolSetup\Structure\UsualItems;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Adds the usual items of a list that the school ticked (decision 91): streams, houses or subjects.
 * An item the school already has, by name or by code, is left as it is. Each item is saved as the
 * list's own form saves it, so it is checked and audited the same way.
 */
final class AddUsualItems
{
    public function __construct(private readonly SaveStructureItem $save) {}

    /**
     * The usual items of the list, each marked if the school already has it.
     *
     * @return list<array<string, mixed>>
     */
    public function offer(StructureList $list): array
    {
        $existing = $this->existing($list);

        return array_map(fn (array $item) => [...$item, 'taken' => $this->isTaken($item, $existing)], UsualItems::for($list->key()));
    }

    /**
     * @param  list<string>  $keys
     * @return list<Model> the items added, in the order of the usual list
     */
    public function handle(StructureList $list, array $keys): array
    {
        return DB::transaction(function () use ($list, $keys) {
            $existing = $this->existing($list);
            $added = [];
            foreach (UsualItems::for($list->key()) as $item) {
                if (! in_array($item['key'], $keys, true) || $this->isTaken($item, $existing)) {
                    continue;
                }
                $fields = $item;
                unset($fields['key']);
                $added[] = $this->save->handle($list, null, $fields);
            }

            return $added;
        });
    }

    /** @return array{names: list<string>, codes: list<string>} lower-cased, of the items not archived */
    private function existing(StructureList $list): array
    {
        $items = $list->model()::query()->whereNull('archived_at')->get();
        $lower = fn (string $column) => array_values($items->map(fn (Model $i) => mb_strtolower((string) $i->getAttribute($column)))->filter()->all());

        return ['names' => $lower('name'), 'codes' => array_key_exists('code', $list->rules()) ? $lower('code') : []];
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array{names: list<string>, codes: list<string>}  $existing
     */
    private function isTaken(array $item, array $existing): bool
    {
        return in_array(mb_strtolower((string) $item['name']), $existing['names'], true)
            || (isset($item['code']) && in_array(mb_strtolower((string) $item['code']), $existing['codes'], true));
    }
}
