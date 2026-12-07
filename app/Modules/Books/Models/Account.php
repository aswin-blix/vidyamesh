<?php

namespace App\Modules\Books\Models;

use App\Modules\Books\Enums\AccountKind;
use App\Platform\Audit\Concerns\Auditable;
use App\Platform\Tenancy\Concerns\BelongsToOrganization;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An account of a legal entity's chart (decision 110; document 10, Section 4), or a group of
 * accounts. Entries are posted only to accounts that are not groups. Never deleted: marked
 * inactive. Its kind and entity never change.
 *
 * @property int $id
 * @property string $ulid
 * @property int $legal_entity_id
 * @property string $code
 * @property string $name
 * @property AccountKind $kind
 * @property bool $is_contra
 * @property bool $is_group
 * @property ?int $parent_id
 * @property ?int $bank_account_id
 * @property bool $is_active
 * @property-read ?Account $parent
 */
class Account extends Model implements TenantOwnedModel
{
    use Auditable;
    use BelongsToOrganization;
    use HasPublicId;

    protected $guarded = ['id', 'ulid', 'organization_id'];

    protected function casts(): array
    {
        return ['kind' => AccountKind::class, 'is_contra' => 'boolean', 'is_group' => 'boolean', 'is_active' => 'boolean'];
    }

    /** @return BelongsTo<Account, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return list<string> */
    protected function auditedFields(): array
    {
        return ['code', 'name', 'parent_id', 'is_active'];
    }

    public function auditLabel(): ?string
    {
        return "{$this->code} {$this->name}";
    }
}
