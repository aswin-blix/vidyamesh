<?php

namespace App\Modules\Students\Models;

use App\Modules\SchoolSetup\Models\SchoolClass;
use App\Modules\Students\Enums\BloodGroup;
use App\Modules\Students\Enums\CwsnType;
use App\Modules\Students\Enums\Gender;
use App\Modules\Students\Enums\Religion;
use App\Modules\Students\Enums\SocialCategory;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Events\EnrollmentChanged;
use App\Modules\Students\Models\Scopes\NotCancelled;
use App\Modules\Students\Support\AadhaarNumber;
use App\Platform\Audit\Concerns\Auditable;
use App\Platform\CustomFields\Concerns\HasCustomFields;
use App\Platform\CustomFields\Contracts\HasCustomFieldValues;
use App\Platform\Files\Models\StoredFile;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A student of this school, one row for their whole time here (decision 90). Class and section
 * are read from the enrollment of a year, never from here. Never deleted; every change is audited.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property string $admission_no
 * @property CarbonImmutable $admission_date
 * @property int $admitted_class_id
 * @property string $full_name
 * @property ?string $name_local
 * @property CarbonImmutable $date_of_birth
 * @property Gender $gender
 * @property ?BloodGroup $blood_group
 * @property ?SocialCategory $category
 * @property ?Religion $religion
 * @property ?string $community
 * @property ?string $mother_tongue
 * @property string $nationality
 * @property ?string $aadhaar_last4
 * @property ?string $aadhaar_no the full number, encrypted; only where the school keeps it (decision 96)
 * @property ?string $aadhaar_no_hash
 * @property ?string $apaar_id
 * @property ?string $pen
 * @property ?string $state_student_id
 * @property bool $is_rte
 * @property ?CwsnType $cwsn_type
 * @property bool $is_minority
 * @property bool $is_bpl
 * @property bool $is_single_girl_child
 * @property ?int $photo_file_id
 * @property ?array{line?: ?string, city?: ?string, state?: ?string, pin_code?: ?string} $address
 * @property ?array{name?: ?string, board?: ?string, last_class?: ?string, tc_no?: ?string, left_on?: ?string} $previous_school
 * @property StudentStatus $status
 * @property ?CarbonImmutable $created_at
 * @property ?CarbonImmutable $updated_at
 * @property-read SchoolClass $admittedClass
 * @property-read ?StoredFile $photo
 * @property-read Collection<int, StudentEnrollment> $enrollments
 */
class Student extends Model implements HasCustomFieldValues, TenantOwnedModel
{
    /** A cancelled admission (decision 104) is left out of everything. */
    protected static function booted(): void
    {
        static::addGlobalScope(new NotCancelled);

        // An RTE admission decides which fee structures apply (decision 113).
        static::updated(function (Student $student): void {
            if ($student->wasChanged('is_rte')) {
                foreach (StudentEnrollment::query()->where('student_id', $student->id)->pluck('id') as $id) {
                    event(new EnrollmentChanged((int) $id));
                }
            }
        });
    }

    use Auditable;
    use BelongsToSchool;
    use HasCustomFields;
    use HasPublicId;

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id', 'status', 'custom_fields', 'aadhaar_no', 'aadhaar_no_hash'];

    protected $hidden = ['aadhaar_no', 'aadhaar_no_hash'];

    protected function casts(): array
    {
        return [
            'admission_date' => 'immutable_date',
            'date_of_birth' => 'immutable_date',
            'gender' => Gender::class,
            'blood_group' => BloodGroup::class,
            'category' => SocialCategory::class,
            'religion' => Religion::class,
            'cwsn_type' => CwsnType::class,
            'status' => StudentStatus::class,
            'is_rte' => 'boolean',
            'is_minority' => 'boolean',
            'is_bpl' => 'boolean',
            'is_single_girl_child' => 'boolean',
            'address' => 'array',
            'previous_school' => 'array',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'aadhaar_no' => 'encrypted',
        ];
    }

    /** The full number with its last four digits and its keyed hash (decision 96). */
    public function keepFullAadhaar(string $digits): void
    {
        $this->aadhaar_no = $digits;
        $this->aadhaar_no_hash = AadhaarNumber::hash($digits);
        $this->aadhaar_last4 = substr($digits, -4);
    }

    public function forgetFullAadhaar(): void
    {
        $this->aadhaar_no = null;
        $this->aadhaar_no_hash = null;
    }

    public function customFieldEntity(): string
    {
        return 'student';
    }

    /** @return BelongsTo<SchoolClass, $this> */
    public function admittedClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'admitted_class_id');
    }

    /** @return BelongsTo<StoredFile, $this> */
    public function photo(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'photo_file_id');
    }

    /** @return HasMany<StudentEnrollment, $this> */
    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class);
    }

    public function auditLabel(): string
    {
        return "{$this->full_name} ({$this->admission_no})";
    }

    /** @return list<string> */
    protected function auditedFields(): array
    {
        return [
            'admission_no', 'admission_date', 'admitted_class_id', 'full_name', 'name_local', 'date_of_birth', 'gender',
            'blood_group', 'category', 'religion', 'community', 'mother_tongue', 'nationality', 'aadhaar_last4', 'apaar_id',
            'pen', 'state_student_id', 'is_rte', 'cwsn_type', 'is_minority', 'is_bpl', 'is_single_girl_child',
            'photo_file_id', 'address', 'previous_school', 'status', 'custom_fields', 'aadhaar_no',
        ];
    }

    /** @return list<string> */
    protected function auditedSensitiveFields(): array
    {
        return ['aadhaar_no'];
    }
}
