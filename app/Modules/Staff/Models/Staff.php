<?php

namespace App\Modules\Staff\Models;

use App\Modules\Staff\Enums\Classification;
use App\Modules\Staff\Enums\Gender;
use App\Modules\Staff\Enums\StaffStatus;
use App\Modules\Staff\Enums\StaffType;
use App\Modules\Staff\Models\Scopes\NotCancelledStaff;
use App\Platform\Audit\Concerns\Auditable;
use App\Platform\CustomFields\Concerns\HasCustomFields;
use App\Platform\CustomFields\Contracts\HasCustomFieldValues;
use App\Platform\Files\Models\StoredFile;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A member of the school's staff, teaching or not (decision 100). Relieved, never deleted; every
 * change is audited.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property string $employee_code
 * @property string $full_name
 * @property ?string $name_local
 * @property Gender $gender
 * @property ?CarbonImmutable $date_of_birth
 * @property ?string $mobile
 * @property ?string $email
 * @property StaffType $staff_type
 * @property ?Classification $classification
 * @property ?int $department_id
 * @property ?int $designation_id
 * @property ?int $reports_to_staff_id
 * @property CarbonImmutable $joined_on
 * @property ?CarbonImmutable $confirmed_on
 * @property ?CarbonImmutable $relieved_on
 * @property ?string $relieving_reason
 * @property StaffStatus $status
 * @property ?CarbonImmutable $created_at
 * @property ?CarbonImmutable $updated_at
 * @property ?int $photo_file_id
 * @property ?array{line?: ?string, city?: ?string, state?: ?string, pin_code?: ?string} $address
 * @property ?CarbonImmutable $police_verified_on
 * @property ?string $aadhaar_last4
 * @property ?string $pan encrypted (decision 101)
 * @property ?string $pan_last4
 * @property ?string $pan_hash
 * @property ?string $bank_account_no encrypted
 * @property ?string $bank_account_last4
 * @property ?string $bank_ifsc
 * @property ?string $bank_name
 * @property-read ?Department $department
 * @property-read ?Designation $designation
 * @property-read ?Staff $reportsTo
 * @property-read ?StoredFile $photo
 */
class Staff extends Model implements HasCustomFieldValues, TenantOwnedModel
{
    /** A cancelled record (decision 105) is left out of everything. */
    protected static function booted(): void
    {
        static::addGlobalScope(new NotCancelledStaff);
    }

    use Auditable;
    use BelongsToSchool;
    use HasCustomFields;
    use HasPublicId;

    protected $table = 'staff';

    /** PAN and bank details are set only through setFinancial() (decision 101). */
    public const FINANCIAL = ['pan', 'pan_last4', 'pan_hash', 'bank_account_no', 'bank_account_last4', 'bank_ifsc', 'bank_name'];

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id', 'status', 'relieved_on', 'relieving_reason', 'custom_fields', ...self::FINANCIAL];

    protected $hidden = ['pan', 'pan_hash', 'bank_account_no'];

    protected function casts(): array
    {
        return [
            'gender' => Gender::class,
            'staff_type' => StaffType::class,
            'classification' => Classification::class,
            'status' => StaffStatus::class,
            'date_of_birth' => 'immutable_date',
            'joined_on' => 'immutable_date',
            'confirmed_on' => 'immutable_date',
            'relieved_on' => 'immutable_date',
            'police_verified_on' => 'immutable_date',
            'address' => 'array',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'pan' => 'encrypted',
            'bank_account_no' => 'encrypted',
        ];
    }

    public function customFieldEntity(): string
    {
        return 'staff';
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeWorking(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('status'), StaffStatus::Active->value);
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** @return BelongsTo<Designation, $this> */
    public function designation(): BelongsTo
    {
        return $this->belongsTo(Designation::class);
    }

    /** @return BelongsTo<Staff, $this> */
    public function reportsTo(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'reports_to_staff_id');
    }

    /** @return BelongsTo<StoredFile, $this> */
    public function photo(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'photo_file_id');
    }

    public function auditLabel(): string
    {
        return "{$this->full_name} ({$this->employee_code})";
    }

    /** @return list<string> */
    protected function auditedFields(): array
    {
        return [
            'employee_code', 'full_name', 'name_local', 'gender', 'date_of_birth', 'mobile', 'email', 'staff_type', 'classification',
            'department_id', 'designation_id', 'reports_to_staff_id', 'joined_on', 'confirmed_on', 'relieved_on', 'relieving_reason',
            'status', 'photo_file_id', 'address', 'custom_fields', 'police_verified_on', 'aadhaar_last4', 'pan', 'bank_account_no', 'bank_ifsc', 'bank_name',
        ];
    }

    /** @return list<string> logged as changed, with the values hidden */
    protected function auditedSensitiveFields(): array
    {
        return ['pan', 'bank_account_no'];
    }

    /** PAN and bank account, each with what shows it masked, and PAN's keyed hash (unique in the school). */
    public function setFinancial(?string $pan, ?string $account, ?string $ifsc, ?string $bank): void
    {
        $this->pan = $pan;
        $this->pan_last4 = $pan === null ? null : substr($pan, -4);
        $this->pan_hash = $pan === null ? null : hash_hmac('sha256', "pan:{$pan}", (string) config('app.key'));
        $this->bank_account_no = $account;
        $this->bank_account_last4 = $account === null ? null : substr($account, -4);
        $this->bank_ifsc = $account === null ? null : $ifsc;
        $this->bank_name = $account === null ? null : $bank;
    }
}
