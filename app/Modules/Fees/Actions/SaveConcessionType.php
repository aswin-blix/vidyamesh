<?php

namespace App\Modules\Fees\Actions;

use App\Modules\Fees\Enums\ConcessionKind;
use App\Modules\Fees\Enums\ConcessionMode;
use App\Modules\Fees\Models\ConcessionType;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Adds, changes, archives and brings back kinds of concession, and adds the usual ones (decision 114). */
final class SaveConcessionType
{
    /** The kinds most schools give: [name, kind, usual mode, usual value]. */
    public const USUAL = [
        'sibling' => ['Sibling concession', ConcessionKind::Sibling, ConcessionMode::Percent, '10.00'],
        'staff_ward' => ['Staff ward concession', ConcessionKind::StaffWard, ConcessionMode::Percent, '50.00'],
        'merit' => ['Merit scholarship', ConcessionKind::Merit, ConcessionMode::Percent, '25.00'],
        'need' => ['Need-based concession', ConcessionKind::Need, null, null],
    ];

    /** @param  array{name: string, kind: string, default_mode?: ?string, default_value?: ?string}  $input */
    public function save(?ConcessionType $type, array $input): ConcessionType
    {
        $mode = ($input['default_mode'] ?? null) ? ConcessionMode::from((string) $input['default_mode']) : null;
        $value = ($input['default_value'] ?? null) === null || $input['default_value'] === '' ? null : (string) $input['default_value'];
        if (($mode === null) !== ($value === null)) {
            throw ValidationException::withMessages(['default_value' => __('fees.concession_default_both')]);
        }
        if ($mode === ConcessionMode::Percent && (float) $value > 100) {
            throw ValidationException::withMessages(['default_value' => __('fees.concession_percent_max')]);
        }
        $type ??= new ConcessionType;
        $type->fill(['name' => trim($input['name']), 'kind' => ConcessionKind::from($input['kind']), 'default_mode' => $mode, 'default_value' => $value]);

        return $this->guard($type);
    }

    /**
     * @param  list<string>  $keys
     * @return list<string> the names added
     */
    public function addUsual(array $keys): array
    {
        $have = ConcessionType::query()->active()->pluck('name')->map(fn (string $n) => mb_strtolower($n))->all();
        $added = [];
        DB::transaction(function () use ($keys, $have, &$added) {
            foreach (array_intersect_key(self::USUAL, array_flip($keys)) as [$name, $kind, $mode, $value]) {
                if (in_array(mb_strtolower($name), $have, true)) {
                    continue;
                }
                ConcessionType::query()->create(['name' => $name, 'kind' => $kind, 'default_mode' => $mode, 'default_value' => $value]);
                $added[] = $name;
            }
        });

        return $added;
    }

    public function archive(ConcessionType $type): ConcessionType
    {
        $type->forceFill(['archived_at' => now()])->save();

        return $type;
    }

    public function restore(ConcessionType $type): ConcessionType
    {
        $type->forceFill(['archived_at' => null]);

        return $this->guard($type);
    }

    private function guard(ConcessionType $type): ConcessionType
    {
        try {
            DB::transaction(fn () => $type->save());
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => __('fees.concession_type_taken', ['name' => $type->name])]);
        }

        return $type;
    }
}
