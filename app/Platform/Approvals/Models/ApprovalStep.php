<?php

namespace App\Platform\Approvals\Models;

use App\Platform\Access\Models\Role;
use App\Platform\Identity\Models\User;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $approval_workflow_id
 * @property int $step_no
 * @property ?int $approver_role_id
 * @property ?int $approver_user_id
 * @property ?string $min_amount
 * @property ?int $escalate_after_hours
 * @property ?int $escalate_to_role_id
 * @property-read ?Role $role
 * @property-read ?User $user
 * @property-read ?Role $escalateTo
 */
class ApprovalStep extends Model implements TenantOwnedModel
{
    use BelongsToSchool;
    use HasPublicId;

    protected $fillable = ['approval_workflow_id', 'step_no', 'approver_role_id', 'approver_user_id', 'min_amount', 'escalate_after_hours', 'escalate_to_role_id'];

    protected function casts(): array
    {
        return ['step_no' => 'integer', 'escalate_after_hours' => 'integer'];
    }

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'approver_role_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_user_id');
    }

    /** @return BelongsTo<Role, $this> */
    public function escalateTo(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'escalate_to_role_id');
    }
}
