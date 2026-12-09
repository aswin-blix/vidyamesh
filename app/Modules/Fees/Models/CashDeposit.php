<?php

namespace App\Modules\Fees\Models;

use App\Modules\SchoolSetup\Models\BankAccount;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Platform\Files\Models\StoredFile;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Counter cash taken to the bank (decision 123; document 10, Section 10): a legal entity's cash, into
 * one of its bank accounts, with the bank's slip. It posts the cash-to-bank entry when the entity's
 * books take it. Only `CashDeposits` writes it; it is never changed or deleted.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property int $legal_entity_id
 * @property int $bank_account_id
 * @property CarbonImmutable $deposited_on
 * @property string $amount
 * @property string $slip_no
 * @property ?int $slip_file_id
 * @property ?string $remarks
 * @property bool $in_books
 * @property int $deposited_by
 * @property CarbonImmutable $created_at
 * @property-read LegalEntity $legalEntity
 * @property-read BankAccount $bankAccount
 * @property-read ?StoredFile $slip
 */
class CashDeposit extends Model implements TenantOwnedModel
{
    use BelongsToSchool;
    use HasPublicId;

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id'];

    protected function casts(): array
    {
        return ['deposited_on' => 'immutable_date', 'amount' => 'decimal:2', 'in_books' => 'boolean', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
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

    /** @return BelongsTo<StoredFile, $this> */
    public function slip(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'slip_file_id');
    }
}
