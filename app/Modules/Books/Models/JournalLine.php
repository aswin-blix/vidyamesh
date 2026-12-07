<?php

namespace App\Modules\Books\Models;

use App\Platform\Tenancy\Concerns\BelongsToOrganization;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One debit or credit of a journal entry (decision 110). Amounts are decimal strings; never floats.
 *
 * @property int $id
 * @property ?int $school_id
 * @property int $journal_entry_id
 * @property int $account_id
 * @property string $debit
 * @property string $credit
 * @property ?string $party_type
 * @property ?int $party_id
 * @property ?string $narration
 * @property-read Account $account
 */
class JournalLine extends Model implements TenantOwnedModel
{
    use BelongsToOrganization;
    use HasPublicId;

    public $timestamps = false;

    protected $guarded = ['id', 'ulid', 'organization_id'];

    protected function casts(): array
    {
        return ['debit' => 'decimal:2', 'credit' => 'decimal:2'];
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
