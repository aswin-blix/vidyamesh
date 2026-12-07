<?php

namespace App\Modules\Books\Models;

use App\Modules\Books\Enums\FiscalYearStatus;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Platform\Audit\Concerns\Auditable;
use App\Platform\Tenancy\Concerns\BelongsToOrganization;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A legal entity's fiscal year, April to March (decision 110), divided into monthly periods. It
 * numbers its journal entries; the database takes the next number when an entry is posted.
 * Never deleted.
 *
 * @property int $id
 * @property string $ulid
 * @property int $legal_entity_id
 * @property string $name 2026-27
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property FiscalYearStatus $status
 * @property int $next_entry_no
 * @property-read LegalEntity $legalEntity
 * @property-read Collection<int, FiscalPeriod> $periods
 */
class FiscalYear extends Model implements TenantOwnedModel
{
    use Auditable;
    use BelongsToOrganization;
    use HasPublicId;

    protected $guarded = ['id', 'ulid', 'organization_id', 'next_entry_no'];

    protected function casts(): array
    {
        return ['starts_on' => 'immutable_date', 'ends_on' => 'immutable_date', 'status' => FiscalYearStatus::class];
    }

    /** @return BelongsTo<LegalEntity, $this> */
    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    /** @return HasMany<FiscalPeriod, $this> */
    public function periods(): HasMany
    {
        return $this->hasMany(FiscalPeriod::class)->orderBy('starts_on');
    }

    /** Whether any entry has been posted in the year. */
    public function hasEntries(): bool
    {
        return $this->next_entry_no > 1;
    }

    /** @return list<string> */
    protected function auditedFields(): array
    {
        return ['name', 'starts_on', 'ends_on', 'status'];
    }

    public function auditLabel(): ?string
    {
        return $this->name;
    }
}
