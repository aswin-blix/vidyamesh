<?php

namespace App\Modules\SchoolSetup\Actions;

use App\Modules\SchoolSetup\Models\SchoolClass;
use App\Modules\SchoolSetup\Structure\ClassList;
use App\Modules\SchoolSetup\Structure\ClassPresets;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Adds a run of the usual classes, from the first to the last chosen (decision 85). A class the
 * school already has, by code or name, is left as it is. Each class added is promoted to the
 * next one in the usual order, if the school has it; Class 12 to none.
 */
final class AddClassPresets
{
    public function __construct(private readonly SaveStructureItem $save) {}

    /** @return list<SchoolClass> the classes added */
    public function handle(string $from, string $to): array
    {
        $presets = ClassPresets::all();
        $codes = array_column($presets, 'code');
        $first = (int) array_search($from, $codes, true);
        $last = (int) array_search($to, $codes, true);
        $run = array_slice($presets, min($first, $last), abs($last - $first) + 1);
        $list = new ClassList;

        return DB::transaction(function () use ($run, $codes, $list) {
            $existing = SchoolClass::query()->active()->get();
            $byCode = $existing->mapWithKeys(fn (SchoolClass $c) => [mb_strtolower($c->code) => $c->ulid])->all();
            $names = $existing->map(fn (SchoolClass $c) => mb_strtolower($c->name))->all();

            // Highest first, so each class can name the next one, added a moment before.
            $added = [];
            foreach (array_reverse($run) as $preset) {
                if (isset($byCode[mb_strtolower($preset['code'])]) || in_array(mb_strtolower($preset['name']), $names, true)) {
                    continue;
                }
                $nextCode = $codes[(int) array_search($preset['code'], $codes, true) + 1] ?? null;
                $class = $this->save->handle($list, null, [
                    'name' => $preset['name'], 'code' => $preset['code'], 'stage' => $preset['stage']->value, 'level' => $preset['level'],
                    'next_class_id' => $nextCode === null ? null : ($byCode[mb_strtolower($nextCode)] ?? null),
                ]);
                $class instanceof SchoolClass || throw new LogicException('Not a SchoolClass.');
                $byCode[mb_strtolower($class->code)] = $class->ulid;
                $added[] = $class;
            }

            return array_reverse($added);
        });
    }
}
