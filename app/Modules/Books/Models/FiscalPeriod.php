<?php

namespace App\Modules\Books\Models;

use App\Modules\Books\Enums\PeriodStatus;
use App\Platform\Approvals\Contracts\ApprovalSubject;
use App\Platform\Audit\Concerns\Auditable;
use App\Platform\Tenancy\Concerns\BelongsToOrganization;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A month of a fiscal year (decision 110). Entries go only into an open period; once the
 * Principal approves locking it, it stays locked and a late correction is dated in an open one.
 *
 * @property int $id
 * @property string $ulid
 * @property int $legal_entity_id
 * @property int $fiscal_year_id
 * @property string $name April 2026
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property PeriodStatus $status
 * @property ?int $locked_by
 * @property ?CarbonImmutable $locked_at
 * @property-read FiscalYear $fiscalYear
 */
class FiscalPeriod extends Model implements ApprovalSubject, TenantOwnedModel
{
    use Auditable;
    use BelongsToOrganization;
    use HasPublicId;

    protected $guarded = ['id', 'ulid', 'organization_id'];

    protected function casts(): array
    {
        return ['starts_on' => 'immutable_date', 'ends_on' => 'immutable_date', 'status' => PeriodStatus::class, 'locked_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<FiscalYear, $this> */
    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class);
    }

    /** A lock waiting for approval is out of date if the period was locked meanwhile. */
    public function approvalFingerprint(): array
    {
        return ['status' => $this->status->value];
    }

    /** @return list<string> */
    protected function auditedFields(): array
    {
        return ['status'];
    }

    public function auditLabel(): ?string
    {
        return $this->name;
    }
}
