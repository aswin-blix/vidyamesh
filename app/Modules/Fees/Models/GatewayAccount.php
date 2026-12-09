<?php

namespace App\Modules\Fees\Models;

use App\Modules\SchoolSetup\Models\BankAccount;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Platform\Audit\Concerns\Auditable;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A legal entity's own merchant account with a payment gateway (decision 124; document 12,
 * Section 3). The secrets are encrypted with the application key and hidden from arrays; only
 * `GatewayAccounts` writes it. Never deleted: a replaced or stopped account is ended.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property int $legal_entity_id
 * @property string $provider
 * @property string $key_id
 * @property string $key_secret
 * @property string $webhook_secret
 * @property int $settlement_bank_account_id
 * @property bool $is_active
 * @property int $connected_by
 * @property CarbonImmutable $checked_at
 * @property ?CarbonImmutable $ended_at
 * @property ?int $ended_by
 * @property CarbonImmutable $created_at
 * @property-read LegalEntity $legalEntity
 * @property-read BankAccount $settlementAccount
 */
class GatewayAccount extends Model implements TenantOwnedModel
{
    use Auditable;
    use BelongsToSchool;
    use HasPublicId;

    public const RAZORPAY = 'razorpay';

    public const FAKE = 'fake';

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id'];

    protected $hidden = ['key_secret', 'webhook_secret'];

    protected function casts(): array
    {
        return [
            'key_secret' => 'encrypted', 'webhook_secret' => 'encrypted', 'is_active' => 'boolean',
            'checked_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * Who connected or ended it is logged; the secrets only as changed, never their values.
     *
     * @return list<string>
     */
    protected function auditedFields(): array
    {
        return ['legal_entity_id', 'provider', 'key_id', 'key_secret', 'webhook_secret', 'settlement_bank_account_id', 'is_active'];
    }

    /** @return list<string> */
    protected function auditedSensitiveFields(): array
    {
        return ['key_secret', 'webhook_secret'];
    }

    public function auditLabel(): ?string
    {
        return "{$this->provider} {$this->maskedKeyId()}";
    }

    /** The key ID with all but its last four characters hidden, as the screen shows it. */
    public function maskedKeyId(): string
    {
        return str_repeat('•', max(0, mb_strlen($this->key_id) - 4)).mb_substr($this->key_id, -4);
    }

    /** @return BelongsTo<LegalEntity, $this> */
    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    /** @return BelongsTo<BankAccount, $this> */
    public function settlementAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'settlement_bank_account_id');
    }
}
