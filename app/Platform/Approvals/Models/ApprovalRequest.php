<?php

namespace App\Platform\Approvals\Models;

use App\Platform\Access\Models\Role;
use App\Platform\Approvals\Enums\RequestStatus;
use App\Platform\Identity\Models\User;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * @phpstan-type Step array{step_no: int, role_id: ?int, user_id: ?int, escalate_after_hours: ?int, escalate_to_role_id: ?int}
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property int $approval_workflow_id
 * @property string $workflow_key
 * @property string $subject_type
 * @property int $subject_id
 * @property string $subject_fingerprint
 * @property string $title
 * @property array<string, mixed> $payload
 * @property ?string $amount
 * @property list<Step> $steps
 * @property RequestStatus $status
 * @property ?int $current_step
 * @property ?int $current_role_id
 * @property ?int $current_user_id
 * @property ?int $escalated_to_role_id
 * @property ?CarbonImmutable $step_started_at
 * @property int $requested_by
 * @property CarbonImmutable $requested_at
 * @property ?CarbonImmutable $decided_at
 * @property-read ?Model $subject
 * @property-read ?User $requester
 * @property-read ?Role $currentRole
 * @property-read ?User $currentUser
 * @property-read ?Role $escalatedTo
 * @property-read Collection<int, ApprovalAction> $actions
 */
class ApprovalRequest extends Model implements TenantOwnedModel
{
    use BelongsToSchool;
    use HasPublicId;

    protected $guarded = ['id'];

    /**
     * What will happen, as the approver reads it, in the order the module gave. Stored as a list of
     * pairs: PostgreSQL keeps a jsonb object's keys in its own order (decision 98).
     *
     * @return Attribute<array<string, mixed>, array<string, mixed>>
     */
    protected function payload(): Attribute
    {
        return Attribute::make(
            get: function (?string $raw): array {
                $stored = json_decode($raw ?? '[]', true) ?: [];

                return array_is_list($stored)
                    ? array_column($stored, 'value', 'key')
                    : $stored;
            },
            set: fn (array $payload) => json_encode(array_map(fn ($key, $value) => ['key' => (string) $key, 'value' => $value], array_keys($payload), $payload), JSON_UNESCAPED_UNICODE),
        );
    }

    protected function casts(): array
    {
        return [
            'steps' => 'array',
            'status' => RequestStatus::class,
            'current_step' => 'integer',
            'step_started_at' => 'immutable_datetime',
            'requested_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
        ];
    }

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return BelongsTo<Role, $this> */
    public function currentRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'current_role_id');
    }

    /** @return BelongsTo<User, $this> */
    public function currentUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'current_user_id');
    }

    /** @return BelongsTo<Role, $this> */
    public function escalatedTo(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'escalated_to_role_id');
    }

    /** @return HasMany<ApprovalAction, $this> */
    public function actions(): HasMany
    {
        return $this->hasMany(ApprovalAction::class)->orderBy('id');
    }

    public function isPending(): bool
    {
        return $this->status === RequestStatus::Pending;
    }

    /** @return ?Step */
    public function currentStepDetails(): ?array
    {
        foreach ($this->steps as $step) {
            if ($step['step_no'] === $this->current_step) {
                return $step;
            }
        }

        return null;
    }

    public function auditSubjectType(): string
    {
        return 'approval_request';
    }
}
