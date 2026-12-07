<?php

namespace App\Modules\Fees\Models;

use App\Modules\Books\Models\Account;
use App\Modules\Fees\Enums\FeeHeadKind;
use App\Modules\SchoolSetup\Models\BankAccount;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Platform\Audit\Concerns\Auditable;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A fee head, such as Tuition Fee or Caution Deposit (decision 111): whom it is collected for,
 * the bank account it settles to and the account of the entity's books it is posted to.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property string $name
 * @property ?string $name_local
 * @property ?string $code
 * @property ?int $fee_group_id
 * @property FeeHeadKind $kind
 * @property int $legal_entity_id
 * @property int $bank_account_id
 * @property int $account_id
 * @property ?string $gst_rate
 * @property bool $is_optional
 * @property bool $is_pro_rated
 * @property int $allocation_priority
 * @property int $sort_order
 * @property ?CarbonImmutable $archived_at
 * @property-read ?FeeGroup $group
 * @property-read LegalEntity $legalEntity
 * @property-read BankAccount $bankAccount
 * @property-read Account $account
 */
class FeeHead extends Model implements TenantOwnedModel
{
    use Auditable;
    use BelongsToSchool;
    use HasPublicId;

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id'];

    protected function casts(): array
    {
        return [
            'kind' => FeeHeadKind::class, 'gst_rate' => 'decimal:2', 'is_optional' => 'boolean', 'is_pro_rated' => 'boolean',
            'archived_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<FeeGroup, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(FeeGroup::class, 'fee_group_id');
    }

    /** @return BelongsTo<LegalEntity, $this> */
    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    /** @return BelongsTo<BankAccount, $this> */
    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull($this->qualifyColumn('archived_at'));
    }

    /** @return list<string> */
    protected function auditedFields(): array
    {
        return ['name', 'name_local', 'code', 'fee_group_id', 'kind', 'legal_entity_id', 'bank_account_id', 'account_id', 'gst_rate', 'is_optional', 'is_pro_rated', 'allocation_priority', 'archived_at'];
    }

    public function auditLabel(): ?string
    {
        return $this->name;
    }
}
