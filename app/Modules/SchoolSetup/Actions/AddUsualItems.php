<?php

namespace App\Modules\SchoolSetup\Actions;

use App\Modules\SchoolSetup\Structure\StructureList;
use App\Modules\SchoolSetup\Structure\UsualItems;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Adds the usual items of a list that the school ticked (decision 91): streams, shifts, houses or
 * subjects. An item the school already has, by name or by code, is left as it is, except that a
 * subject of the same name without a board code is given the set's board code. Each item is saved
 * as the list's own form saves it, so it is checked and audited the same way.
 */
final class AddUsualItems
{
    /** Fields the school may have left empty that a usual item fills in on an item of the same name. */
    private const FILLS = ['board_code'];

    public function __construct(private readonly SaveStructureItem $save) {}

    /**
     * The list's sets of usual items, each item marked `taken` if the school already has it, or
     * `fills` if it would only fill in what the school's item of that name left empty.
     *
     * @return list<array{key: string, items: list<array<string, mixed>>}>
     */
    public function offer(StructureList $list): array
    {
        $existing = $this->existing($list);
        $sets = [];
        foreach (UsualItems::sets($list->key()) as $key => $items) {
            $sets[] = ['key' => $key, 'items' => array_map(function (array $item) use ($existing) {
                $status = $this->status($item, $existing);

                return [...$item, 'taken' => $status === 'taken', 'fills' => $status === 'fills'];
            }, $items)];
        }

        return $sets;
    }

    /**
     * @param  list<string>  $keys
     * @return array{added: list<Model>, filled: list<Model>} in the order of the usual list
     */
    public function handle(StructureList $list, string $set, array $keys): array
    {
        return DB::transaction(function () use ($list, $set, $keys) {
            $added = [];
            $filled = [];
            foreach (UsualItems::for($list->key(), $set) as $item) {
                if (! in_array($item['key'], $keys, true)) {
                    continue;
                }
                // Looked at again for each item, so two items of one set never clash.
                $existing = $this->existing($list);
                $status = $this->status($item, $existing);
                $fields = array_diff_key($item, array_flip(UsualItems::NOT_FIELDS));
                if ($status === 'new') {
                    $added[] = $this->save->handle($list, null, $fields);
                } elseif ($status === 'fills' && ($same = $this->sameName($item, $existing)) !== null) {
                    $filled[] = $this->save->handle($list, $same, [...$list->present($same), ...array_intersect_key($fields, array_flip(self::FILLS))]);
                }
            }

            return ['added' => $added, 'filled' => $filled];
        });
    }

    /** @return list<Model> the items not archived */
    private function existing(StructureList $list): array
    {
        return array_values($list->model()::query()->whereNull('archived_at')->get()->all());
    }

    /**
     * new: the school does not have it. fills: the school has one of that name that left a field
     * empty which this item fills, and no other item has its code. taken: otherwise.
     *
     * @param  array<string, mixed>  $item
     * @param  list<Model>  $existing
     */
    private function status(array $item, array $existing): string
    {
        $same = $this->sameName($item, $existing);
        $code = mb_strtolower((string) ($item['code'] ?? ''));
        $codeTaken = $code !== '' && array_filter($existing, fn (Model $e) => $e !== $same && mb_strtolower((string) $e->getAttribute('code')) === $code) !== [];
        if ($same === null) {
            return $codeTaken ? 'taken' : 'new';
        }
        foreach (self::FILLS as $field) {
            if (($item[$field] ?? null) !== null && blank($same->getAttribute($field))) {
                return 'fills';
            }
        }

        return 'taken';
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  list<Model>  $existing
     */
    private function sameName(array $item, array $existing): ?Model
    {
        $name = mb_strtolower((string) $item['name']);
        foreach ($existing as $e) {
            if (mb_strtolower((string) $e->getAttribute('name')) === $name) {
                return $e;
            }
        }

        return null;
    }
}
