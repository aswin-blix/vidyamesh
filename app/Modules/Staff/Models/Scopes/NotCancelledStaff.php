<?php

namespace App\Modules\Staff\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * A cancelled staff record (an import rolled back, decision 105) is kept, never deleted, and left
 * out of everything: lists, pages, search, allocations and the checks for numbers already given.
 *
 * @implements Scope<Model>
 */
final class NotCancelledStaff implements Scope
{
    /** @param  Builder<covariant Model>  $builder */
    public function apply(Builder $builder, Model $model): void
    {
        $builder->where($model->qualifyColumn('status'), '<>', 'cancelled');
    }
}
