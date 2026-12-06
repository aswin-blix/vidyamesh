<?php

namespace App\Modules\Guardians\Models;

use App\Modules\Guardians\Enums\Relation;
use App\Modules\Students\Models\Student;
use App\Platform\Audit\Concerns\Auditable;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A guardian's link to a student of this school (decision 94), with how they are related and what
 * they may do. Ended with a reason, never deleted; an ended link never changes.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property int $guardian_id
 * @property int $student_id
 * @property Relation $relation
 * @property bool $is_primary_contact
 * @property bool $is_fee_payer
 * @property bool $lives_with
 * @property bool $can_pickup
 * @property bool $custody_restricted
 * @property ?string $restriction_note
 * @property ?CarbonImmutable $ended_at
 * @property ?string $ended_reason
 * @property ?int $ended_by
 * @property-read Guardian $guardian
 * @property-read Student $student
 */
class GuardianLink extends Model implements TenantOwnedModel
{
    use Auditable;
    use BelongsToSchool;
    use HasPublicId;

    protected $table = 'guardian_student';

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id', 'ended_at', 'ended_reason', 'ended_by'];

    protected function casts(): array
    {
        return [
            'relation' => Relation::class, 'is_primary_contact' => 'boolean', 'is_fee_payer' => 'boolean', 'lives_with' => 'boolean',
            'can_pickup' => 'boolean', 'custody_restricted' => 'boolean', 'ended_at' => 'immutable_datetime',
        ];
    }

    /** @param  Builder<GuardianLink>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('ended_at');
    }

    /** @return BelongsTo<Guardian, $this> */
    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class);
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function auditLabel(): string
    {
        $this->loadMissing(['guardian', 'student']);

        return "{$this->guardian->full_name} – {$this->student->full_name} ({$this->student->admission_no})";
    }

    /** @return list<string> */
    protected function auditedFields(): array
    {
        return ['guardian_id', 'student_id', 'relation', 'is_primary_contact', 'is_fee_payer', 'lives_with', 'can_pickup', 'custody_restricted', 'restriction_note', 'ended_at', 'ended_reason'];
    }
}
