<?php

namespace App\Platform\Audit\Models;

use App\Platform\Identity\Models\User;
use App\Platform\Tenancy\Models\School;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One entry of the audit log. Written only by AuditLogger, never changed or removed:
 * the database refuses both. Row-level security limits each scope to its own entries.
 *
 * @property int $id
 * @property string $ulid
 * @property ?int $organization_id
 * @property ?int $school_id
 * @property ?int $user_id
 * @property ?int $impersonator_id
 * @property string $event
 * @property ?string $subject_type
 * @property ?int $subject_id
 * @property ?string $subject_label
 * @property ?array<string, mixed> $old_values
 * @property ?array<string, mixed> $new_values
 * @property ?string $reason
 * @property ?string $ip
 * @property ?string $request_id
 * @property CarbonImmutable $occurred_at
 * @property-read ?User $user
 * @property-read ?User $impersonator
 * @property-read ?School $school
 */
class AuditLog extends Model
{
    use HasPublicId;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'occurred_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<School, $this> */
    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    /** @return BelongsTo<User, $this> */
    public function impersonator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'impersonator_id');
    }
}
