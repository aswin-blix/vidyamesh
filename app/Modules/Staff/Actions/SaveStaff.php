<?php

namespace App\Modules\Staff\Actions;

use App\Modules\Staff\Enums\StaffStatus;
use App\Modules\Staff\Enums\StaffType;
use App\Modules\Staff\Models\Department;
use App\Modules\Staff\Models\Designation;
use App\Modules\Staff\Models\Staff;
use App\Modules\Staff\StaffServiceProvider;
use App\Platform\Files\FileStorage;
use App\Platform\Files\Models\StoredFile;
use App\Platform\Sequences\Sequences;
use App\Platform\Tenancy\Models\State;
use App\Support\Phone;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PDOException;

/**
 * Adds a member of staff and changes their details (decision 100). Adding takes the next employee
 * number unless one is typed, as for a member of staff who joined before the school used
 * Vidyamesh. Relieving is RelieveStaff's. The model's audit records every change.
 */
final class SaveStaff
{
    /** How many numbers of the series may already be taken by hand before giving up. */
    private const MAX_SKIPS = 500;

    public function __construct(private readonly Sequences $sequences, private readonly FileStorage $files) {}

    /** @param  array<string, mixed>  $data  validated by StaffRequest */
    public function add(array $data, int $userId): Staff
    {
        $staff = new Staff($this->attributes($data, null));
        $staff->status = StaffStatus::Active;
        $staff->fillCustomFields((array) ($data['custom_fields'] ?? []));
        $photo = $this->newPhoto($data, null, $userId);
        $staff->photo_file_id = $photo?->id;

        return $this->guard(fn () => DB::transaction(function () use ($staff, $data, $photo) {
            $staff->employee_code = $this->employeeCode($data['employee_code'] ?? null);
            $staff->save();
            if ($photo !== null) {
                $this->files->attach($photo, $staff);
            }

            return $staff;
        }));
    }

    /** @param  array<string, mixed>  $data  validated by StaffRequest */
    public function update(Staff $staff, array $data, int $userId): Staff
    {
        if ($staff->status === StaffStatus::Relieved) {
            throw ValidationException::withMessages(['staff' => __('staff.relieved_unchanged', ['name' => $staff->full_name])]);
        }
        $staff->fill($this->attributes($data, $staff));
        if (isset($data['employee_code'])) {
            $staff->employee_code = (string) $data['employee_code'];
            if ($staff->isDirty('employee_code')) {
                $this->assertCodeFree($staff->employee_code, $staff->id);
            }
        }
        $staff->fillCustomFields((array) ($data['custom_fields'] ?? []));
        $current = $staff->photo_file_id === null ? null : StoredFile::query()->find($staff->photo_file_id);
        $photo = $this->newPhoto($data, $current, $userId);
        if (($data['photo'] ?? null) === null) {
            $staff->photo_file_id = null;
        } elseif ($photo !== null) {
            $staff->photo_file_id = $photo->id;
        }

        return $this->guard(fn () => DB::transaction(function () use ($staff, $photo) {
            $staff->save();
            if ($photo !== null) {
                $this->files->attach($photo, $staff);
            }

            return $staff;
        }));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data, ?Staff $staff): array
    {
        $mobile = null;
        if (($data['mobile'] ?? null) !== null) {
            $mobile = Phone::normalize((string) $data['mobile']) ?? throw ValidationException::withMessages(['mobile' => __('staff.mobile_invalid')]);
        }
        $teaching = $data['staff_type'] === StaffType::Teaching->value;

        return [
            'full_name' => $data['full_name'],
            'name_local' => $data['name_local'] ?? null,
            'gender' => $data['gender'],
            'date_of_birth' => $data['date_of_birth'] ?? null,
            'mobile' => $mobile,
            'email' => isset($data['email']) ? mb_strtolower((string) $data['email']) : null,
            'staff_type' => $data['staff_type'],
            // Only a teacher has a classification.
            'classification' => $teaching ? ($data['classification'] ?? null) : null,
            'department_id' => $this->listItem(Department::class, $data['department'] ?? null, 'department', $staff?->department_id),
            'designation_id' => $this->listItem(Designation::class, $data['designation'] ?? null, 'designation', $staff?->designation_id),
            'reports_to_staff_id' => $this->manager($data['reports_to'] ?? null, $staff),
            'joined_on' => $data['joined_on'],
            'confirmed_on' => $data['confirmed_on'] ?? null,
            'address' => $this->address($data['address'] ?? null),
            'police_verified_on' => $data['police_verified_on'] ?? null,
            'aadhaar_last4' => $data['aadhaar_last4'] ?? null,
        ];
    }

    /**
     * A department or designation by its public ID. An archived one is refused, unless it is the
     * one the person already has: archiving a name does not change anyone's record.
     *
     * @param  class-string<Department|Designation>  $model
     */
    private function listItem(string $model, ?string $ulid, string $field, ?int $current): ?int
    {
        if ($ulid === null) {
            return null;
        }
        $item = $model::query()->where('ulid', $ulid)->first();
        if ($item === null || ($item->archived_at !== null && $item->id !== $current)) {
            throw ValidationException::withMessages([$field => __("staff.{$field}_unknown")]);
        }

        return $item->id;
    }

    /** Whom this person reports to: a working member of staff, never themselves or someone below them. */
    private function manager(?string $ulid, ?Staff $staff): ?int
    {
        if ($ulid === null) {
            return null;
        }
        $manager = Staff::query()->working()->where('ulid', $ulid)->first()
            ?? throw ValidationException::withMessages(['reports_to' => __('staff.manager_unknown')]);
        if ($staff !== null) {
            // Walking up from the manager must never reach this person.
            for ($at = $manager, $steps = 0; $at !== null && $steps < 50; $at = $at->reportsTo, $steps++) {
                if ($at->id === $staff->id) {
                    throw ValidationException::withMessages(['reports_to' => __('staff.manager_loop')]);
                }
            }
        }

        return $manager->id;
    }

    /**
     * @param  ?array<string, ?string>  $address
     * @return ?array<string, ?string>
     */
    private function address(?array $address): ?array
    {
        $values = array_filter($address ?? [], fn ($v) => $v !== null && $v !== '');
        if (isset($values['state']) && ! State::query()->where('gst_code', $values['state'])->exists()) {
            throw ValidationException::withMessages(['address.state' => __('staff.state_unknown')]);
        }
        // In the order PostgreSQL keeps jsonb keys, so an unchanged value is not seen as changed.
        uksort($values, fn (string $a, string $b) => [strlen($a), $a] <=> [strlen($b), $b]);

        return $values === [] ? null : $values;
    }

    private function employeeCode(?string $typed): string
    {
        if ($typed !== null) {
            $this->assertCodeFree($typed, null);

            return $typed;
        }
        for ($i = 0; $i <= self::MAX_SKIPS; $i++) {
            $code = $this->sequences->next(StaffServiceProvider::EMPLOYEE_SERIES);
            if (! $this->codeTaken($code, null)) {
                return $code;
            }
        }

        throw ValidationException::withMessages(['employee_code' => __('staff.employee_code_full')]);
    }

    private function assertCodeFree(string $code, ?int $except): void
    {
        if ($this->codeTaken($code, $except)) {
            throw ValidationException::withMessages(['employee_code' => __('staff.employee_code_taken', ['code' => $code])]);
        }
    }

    private function codeTaken(string $code, ?int $except): bool
    {
        return Staff::query()->whereLike('employee_code', addcslashes($code, '%_\\'))
            ->when($except !== null, fn ($q) => $q->whereKeyNot($except))->exists();
    }

    /**
     * A photo the form sent that the person does not have yet: uploaded by this user as a staff
     * photo, confirmed and not used elsewhere.
     *
     * @param  array<string, mixed>  $data
     */
    private function newPhoto(array $data, ?StoredFile $current, int $userId): ?StoredFile
    {
        $id = $data['photo'] ?? null;
        if ($id === null || $id === $current?->ulid) {
            return null;
        }
        $file = StoredFile::query()->where('ulid', (string) $id)->first();
        if ($file === null || $file->category !== StaffServiceProvider::PHOTO_FILES || ! $file->isUploaded()
            || $file->uploaded_by !== $userId || $file->owner_type !== null) {
            throw ValidationException::withMessages(['photo' => __('staff.photo_invalid')]);
        }

        return $file;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $save
     * @return T
     */
    private function guard(callable $save): mixed
    {
        try {
            return $save();
        } catch (PDOException $e) {
            if (str_contains($e->getMessage(), 'staff_employee_code_unique')) {
                throw ValidationException::withMessages(['employee_code' => __('staff.employee_code_raced')]);
            }
            throw $e;
        }
    }
}
