<?php

namespace App\Modules\Fees\Actions;

use App\Modules\Fees\Models\FeeGroup;
use App\Modules\Fees\Models\FeeHead;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Adds, renames, archives and brings back fee groups (decision 111). Nothing is deleted. */
final class SaveFeeGroup
{
    /** @param  array{name: string, sort_order?: ?int}  $input */
    public function save(?FeeGroup $group, array $input): FeeGroup
    {
        $group ??= new FeeGroup;
        $group->fill(['name' => trim($input['name']), 'sort_order' => $input['sort_order'] ?? $group->sort_order ?? 0]);

        return $this->guard($group);
    }

    public function archive(FeeGroup $group): FeeGroup
    {
        if (FeeHead::query()->active()->where('fee_group_id', $group->id)->exists()) {
            throw ValidationException::withMessages(['group' => __('fees.group_has_heads', ['name' => $group->name])]);
        }
        $group->forceFill(['archived_at' => now()])->save();

        return $group;
    }

    public function restore(FeeGroup $group): FeeGroup
    {
        $group->forceFill(['archived_at' => null]);

        return $this->guard($group);
    }

    private function guard(FeeGroup $group): FeeGroup
    {
        try {
            DB::transaction(fn () => $group->save());
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => __('fees.group_name_taken', ['name' => $group->name])]);
        }

        return $group;
    }
}
