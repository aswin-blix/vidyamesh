<?php

namespace App\Modules\SchoolSetup\Models;

use App\Modules\SchoolSetup\Enums\BankAccountType;
use App\Platform\Tenancy\Concerns\BelongsToOrganization;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A bank account of a legal entity (decision 79). The number is encrypted; screens and the
 * audit log see only its last four digits. Never deleted: marked inactive.
 *
 * @property int $id
 * @property string $ulid
 * @property int $organization_id
 * @property int $legal_entity_id
 * @property string $bank_name
 * @property ?string $branch
 * @property string $account_no encrypted
 * @property string $account_no_last4
 * @property string $account_no_hash
 * @property string $ifsc
 * @property BankAccountType $account_type
 * @property bool $is_active
 * @property-read LegalEntity $legalEntity
 */
class BankAccount extends Model implements TenantOwnedModel
{
    use BelongsToOrganization;
    use HasPublicId;

    protected $guarded = ['id', 'ulid', 'organization_id', 'account_no', 'account_no_last4', 'account_no_hash'];

    protected $hidden = ['account_no', 'account_no_hash'];

    protected function casts(): array
    {
        return [
            'account_no' => 'encrypted',
            'account_type' => BankAccountType::class,
            'is_active' => 'boolean',
        ];
    }

    /** Sets the number with its last four digits and its keyed hash. */
    public function setNumber(string $digits): void
    {
        $this->account_no = $digits;
        $this->account_no_last4 = substr($digits, -4);
        $this->account_no_hash = self::hashNumber($digits);
    }

    public static function hashNumber(string $digits): string
    {
        return hash_hmac('sha256', $digits, (string) config('app.key'));
    }

    /** XXXX1234 */
    public function maskedNumber(): string
    {
        return 'XXXX'.$this->account_no_last4;
    }

    /** @return BelongsTo<LegalEntity, $this> */
    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }
}
