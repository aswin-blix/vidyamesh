<?php

namespace App\Modules\Students\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * A cancelled admission (an import rolled back, decision 104) is kept, never deleted, and left
 * out of everything: lists, pages, counts, search, and the checks for numbers already given.
 *
 * @implements Scope<Model>
 */
final class NotCancelled implements Scope
{
    public const STATUS = 'cancelled';

    /** @param  Builder<covariant Model>  $builder */
    public function apply(Builder $builder, Model $model): void
    {
        $builder->where($model->qualifyColumn('status'), '<>', self::STATUS);
    }
}
