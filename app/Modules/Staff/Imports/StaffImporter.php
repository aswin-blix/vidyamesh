<?php

namespace App\Modules\Staff\Imports;

use App\Modules\Staff\Actions\SaveStaff;
use App\Modules\Staff\Enums\StaffStatus;
use App\Modules\Staff\Models\Department;
use App\Modules\Staff\Models\Designation;
use App\Modules\Staff\Models\Staff;
use App\Modules\Staff\Models\StaffDocument;
use App\Modules\Staff\Models\StaffQualification;
use App\Modules\Staff\Models\TeachingAllocation;
use App\Platform\Identity\Store\UserDirectory;
use App\Platform\Imports\Contracts\Importer;
use App\Platform\Imports\Enums\ColumnType;
use App\Platform\Imports\ImportColumn;
use App\Platform\Imports\ImportContext;
use App\Platform\Imports\RowCheck;
use App\Platform\Imports\Values;
use App\Platform\Tenancy\Models\State;
use App\Support\Phone;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Staff from a spreadsheet (decision 105; plan, Phase 2 M4). Each row adds a member of staff as
 * Add staff does: the employee number of the series unless one is typed, department and
 * designation by name. PAN and bank accounts are not imported: they are changed only with the
 * password asked again (decision 101). Sign-ins are given afterwards, one by one (decision 103).
 * A rolled-back row's record is cancelled, never deleted.
 */
final class StaffImporter implements Importer
{
    public function __construct(private readonly SaveStaff $save, private readonly UserDirectory $users) {}

    public function columns(): array
    {
        $c = fn (string $key) => "staff.import.columns.{$key}";

        return [
            new ImportColumn('employee_code', $c('employee_code'), example: 'E014', aliases: ['Emp No', 'Emp Code', 'Employee No', 'Employee ID', 'Staff ID'], maxLength: 30),
            new ImportColumn('full_name', $c('full_name'), required: true, example: 'S. Lakshmi', aliases: ['Name', 'Staff name', 'Name of the staff'], maxLength: 150),
            new ImportColumn('name_local', $c('name_local'), example: 'சு. லட்சுமி', aliases: ['Name in Tamil', 'Tamil name'], maxLength: 150),
            new ImportColumn('gender', $c('gender'), ColumnType::Choice, required: true, example: 'Female', options: [
                'male' => ['M', 'Male', 'Mr'], 'female' => ['F', 'Female', 'Mrs', 'Ms'], 'transgender' => ['T', 'TG', 'Transgender'],
            ], aliases: ['Sex']),
            new ImportColumn('date_of_birth', $c('date_of_birth'), ColumnType::Date, example: '21/07/1985', aliases: ['DOB', 'Birth date']),
            new ImportColumn('mobile', $c('mobile'), ColumnType::Mobile, example: '9840022334', aliases: ['Mobile No', 'Phone', 'Contact number', 'Cell']),
            new ImportColumn('email', $c('email'), ColumnType::Email, example: 'lakshmi@school.example', aliases: ['Email ID', 'Mail']),
            new ImportColumn('staff_type', $c('staff_type'), ColumnType::Choice, required: true, example: 'Teaching', options: [
                'teaching' => ['Teaching', 'Teacher', 'T', 'Academic'], 'non_teaching' => ['Non-teaching', 'Non teaching', 'NT', 'Office', 'Support', 'Non-academic'],
            ], aliases: ['Type', 'Category', 'Staff type']),
            new ImportColumn('classification', $c('classification'), ColumnType::Choice, example: 'TGT', options: [
                'ntt' => ['NTT', 'Nursery'], 'prt' => ['PRT', 'Primary'], 'tgt' => ['TGT', 'Trained graduate'], 'pgt' => ['PGT', 'Post graduate'], 'other' => ['Other'],
            ], aliases: ['Cadre', 'Grade']),
            new ImportColumn('designation', $c('designation'), ColumnType::Lookup, example: 'TGT', aliases: ['Post', 'Position']),
            new ImportColumn('department', $c('department'), ColumnType::Lookup, example: 'Mathematics', aliases: ['Dept', 'Subject department']),
            new ImportColumn('joined_on', $c('joined_on'), ColumnType::Date, required: true, example: '02/06/2014', aliases: ['DOJ', 'Date of joining', 'Joining date']),
            new ImportColumn('confirmed_on', $c('confirmed_on'), ColumnType::Date, example: '01/06/2015', aliases: ['Date of confirmation', 'Confirmed']),
            new ImportColumn('police_verified_on', $c('police_verified_on'), ColumnType::Date, example: '14/08/2014', aliases: ['Police verification', 'PV date']),
            new ImportColumn('aadhaar', $c('aadhaar'), example: '1234', aliases: ['Aadhaar No', 'Aadhaar number', 'UID'], maxLength: 20),
            new ImportColumn('address_line', $c('address_line'), example: '4, Bharathi Street, Mylapore', aliases: ['Address'], maxLength: 300),
            new ImportColumn('city', $c('city'), example: 'Chennai', aliases: ['Town'], maxLength: 100),
            new ImportColumn('state', $c('state'), ColumnType::Lookup, example: 'Tamil Nadu'),
            new ImportColumn('pin_code', $c('pin_code'), example: '600004', aliases: ['PIN', 'Pincode'], rules: ['regex:/^[1-9][0-9]{5}$/'], maxLength: 10),
        ];
    }

    public function customFieldEntity(): string
    {
        return 'staff';
    }

    public function lookup(string $column, string $text): int|string|null
    {
        $wanted = Values::comparable($text);
        $match = fn (iterable $items, callable $field) => collect($items)->first(fn ($item) => Values::comparable((string) $field($item)) === $wanted);

        return match ($column) {
            'department' => $match(Department::query()->active()->get(), fn (Department $d) => $d->name)?->ulid,
            'designation' => $match(Designation::query()->active()->get(), fn (Designation $d) => $d->name)?->ulid,
            'state' => $match(State::query()->get(), fn (State $s) => $s->name)->gst_code ?? State::query()->where('gst_code', trim($text))->value('gst_code'),
            default => null,
        };
    }

    public function check(array $values, int $rowNo, ImportContext $context): RowCheck
    {
        $check = new RowCheck;
        $joined = CarbonImmutable::parse((string) $values['joined_on']);
        if (isset($values['date_of_birth']) && CarbonImmutable::parse((string) $values['date_of_birth'])->greaterThanOrEqualTo($joined)) {
            $check->error('date_of_birth', __('staff.born_before_joining'));
        }
        if (isset($values['confirmed_on']) && CarbonImmutable::parse((string) $values['confirmed_on'])->lessThan($joined)) {
            $check->error('confirmed_on', __('staff.confirmed_after_joining'));
        }
        if (isset($values['police_verified_on']) && CarbonImmutable::parse((string) $values['police_verified_on'])->isFuture()) {
            $check->error('police_verified_on', __('staff.import.not_future'));
        }
        if (($values['classification'] ?? null) !== null && $values['staff_type'] !== 'teaching') {
            $check->warn(__('staff.import.classification_dropped'));
        }

        $code = $values['employee_code'] ?? null;
        if ($code !== null) {
            if (preg_match('/^[A-Za-z0-9\/\-_. ]+$/', (string) $code) !== 1) {
                $check->error('employee_code', __('staff.import.code_invalid'));
            } elseif (Staff::query()->whereLike('employee_code', addcslashes((string) $code, '%_\\'))->exists()) {
                $check->error('employee_code', __('staff.employee_code_taken', ['code' => $code]));
            } elseif (($earlier = $context->seen('employee_code', (string) $code, $rowNo)) !== null) {
                $check->error('employee_code', __('staff.import.same_as_row', ['row' => $earlier]));
            }
        }

        $aadhaar = isset($values['aadhaar']) ? preg_replace('/[\s\-]/', '', (string) $values['aadhaar']) : null;
        if ($aadhaar !== null && $aadhaar !== '' && ! in_array(strlen($aadhaar), [4, 12], true)) {
            $check->error('aadhaar', __('staff.import.aadhaar_invalid'));
        }

        // The same person twice: a mobile number or email already on the staff, or earlier in the file.
        foreach (['mobile', 'email'] as $field) {
            $value = $values[$field] ?? null;
            if ($value === null) {
                continue;
            }
            $stored = $field === 'mobile' ? Phone::normalize((string) $value) : mb_strtolower((string) $value);
            if (($earlier = $context->seen($field, (string) $stored, $rowNo)) !== null) {
                $check->warn(__("staff.import.same_{$field}_as_row", ['row' => $earlier]));
            } elseif (($other = Staff::query()->where($field, $stored)->value('full_name')) !== null) {
                $check->warn(__("staff.import.same_{$field}_here", ['name' => $other]));
            }
        }

        return $check;
    }

    public function persist(array $values, ImportContext $context): Model
    {
        $aadhaar = isset($values['aadhaar']) ? preg_replace('/[\s\-]/', '', (string) $values['aadhaar']) : null;

        return $this->save->add([
            'employee_code' => $values['employee_code'] ?? null,
            'full_name' => $values['full_name'],
            'name_local' => $values['name_local'] ?? null,
            'gender' => $values['gender'],
            'date_of_birth' => $values['date_of_birth'] ?? null,
            'mobile' => $values['mobile'] ?? null,
            'email' => $values['email'] ?? null,
            'staff_type' => $values['staff_type'],
            'classification' => $values['classification'] ?? null,
            'department' => $values['department'] ?? null,
            'designation' => $values['designation'] ?? null,
            'joined_on' => $values['joined_on'],
            'confirmed_on' => $values['confirmed_on'] ?? null,
            // Only the last four digits of Aadhaar are kept for staff (decision 101).
            'aadhaar_last4' => $aadhaar === null || $aadhaar === '' ? null : substr($aadhaar, -4),
            'police_verified_on' => $values['police_verified_on'] ?? null,
            'address' => ['line' => $values['address_line'] ?? null, 'city' => $values['city'] ?? null, 'state' => $values['state'] ?? null, 'pin_code' => $values['pin_code'] ?? null],
            'custom_fields' => (array) ($values['custom_fields'] ?? []),
        ], $context->batch->started_by);
    }

    /** Used since: changed, relieved, given a sign-in, teaching, qualifications or documents. */
    public function inUse(Model $record): bool
    {
        if (! $record instanceof Staff) {
            return true;
        }

        return ($record->created_at !== null && $record->updated_at?->greaterThan($record->created_at->addMinute()) === true)
            || $record->status !== StaffStatus::Active
            || TeachingAllocation::query()->where('staff_id', $record->id)->exists()
            || StaffQualification::query()->where('staff_id', $record->id)->exists()
            || StaffDocument::query()->where('staff_id', $record->id)->exists()
            || $this->users->staffMembershipFor($record->school_id, $record->id) !== null;
    }

    /** Cancels the record (never deleted, decision 105). */
    public function undo(Model $record): void
    {
        if ($record instanceof Staff) {
            $record->forceFill(['status' => StaffStatus::Cancelled])->save();
        }
    }
}
