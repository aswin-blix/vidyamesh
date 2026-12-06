<?php

namespace App\Modules\SchoolSetup\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * An item of the school's academic structure: archived instead of deleted, and brought back
 * the same way (decision 85). The table has a nullable `archived_at`.
 */
trait Archivable
{
    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull($this->qualifyColumn('archived_at'));
    }
}
