<?php

namespace App\Modules\SchoolSetup\Models;

use App\Modules\SchoolSetup\Enums\AccountingBasis;
use App\Modules\SchoolSetup\Enums\LegalEntityKind;
use App\Platform\Tenancy\Concerns\BelongsToOrganization;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A trust, society or company the organization's schools collect money for (decision 79).
 * Shared by every school of the organization. Never deleted: marked inactive.
 *
 * @property int $id
 * @property string $ulid
 * @property int $organization_id
 * @property string $name
 * @property LegalEntityKind $kind
 * @property ?string $pan encrypted
 * @property ?string $tan
 * @property ?string $gstin
 * @property ?string $registration_no
 * @property ?string $address
 * @property ?AccountingBasis $accounting_basis
 * @property ?CarbonImmutable $books_start_on
 * @property bool $is_active
 * @property-read Collection<int, BankAccount> $bankAccounts
 */
class LegalEntity extends Model implements TenantOwnedModel
{
    use BelongsToOrganization;
    use HasPublicId;

    protected $guarded = ['id', 'ulid', 'organization_id'];

    protected $hidden = ['pan'];

    protected function casts(): array
    {
        return [
            'kind' => LegalEntityKind::class,
            'pan' => 'encrypted',
            'accounting_basis' => AccountingBasis::class,
            'books_start_on' => 'immutable_date',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<BankAccount, $this> */
    public function bankAccounts(): HasMany
    {
        return $this->hasMany(BankAccount::class);
    }
}
