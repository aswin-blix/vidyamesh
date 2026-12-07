<?php

namespace App\Modules\Books\Models;

use App\Platform\Audit\Concerns\Auditable;
use App\Platform\Tenancy\Concerns\BelongsToOrganization;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Which account of an entity a posting rule uses for a system key, such as `cash` or
 * `fees_receivable` (document 10, Section 4): accounts can be renamed or renumbered and the
 * rules still find them.
 *
 * @property int $id
 * @property int $legal_entity_id
 * @property string $system_key
 * @property int $account_id
 * @property-read Account $account
 */
class AccountMapping extends Model implements TenantOwnedModel
{
    use Auditable;
    use BelongsToOrganization;
    use HasPublicId;

    protected $guarded = ['id', 'ulid', 'organization_id'];

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** @return list<string> */
    protected function auditedFields(): array
    {
        return ['system_key', 'account_id'];
    }

    public function auditLabel(): ?string
    {
        return $this->system_key;
    }
}
