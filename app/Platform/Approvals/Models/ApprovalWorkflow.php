<?php

namespace App\Platform\Approvals\Models;

use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property string $key
 * @property bool $is_active
 * @property ?string $min_amount
 * @property array<string, mixed> $conditions
 * @property-read Collection<int, ApprovalStep> $steps
 */
class ApprovalWorkflow extends Model implements TenantOwnedModel
{
    use BelongsToSchool;
    use HasPublicId;

    protected $fillable = ['key', 'is_active', 'min_amount', 'conditions'];

    protected $attributes = ['is_active' => true, 'conditions' => '{}'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'conditions' => 'array'];
    }

    /** @return HasMany<ApprovalStep, $this> */
    public function steps(): HasMany
    {
        return $this->hasMany(ApprovalStep::class)->orderBy('step_no');
    }

    public function auditSubjectType(): string
    {
        return 'approval_workflow';
    }
}
