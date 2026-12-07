<?php

namespace App\Modules\Staff\Actions;

use App\Modules\Staff\Enums\StaffStatus;
use App\Modules\Staff\Models\Staff;
use App\Modules\Staff\Models\StaffDocument;
use App\Modules\Staff\Models\StaffQualification;
use App\Modules\Staff\StaffServiceProvider;
use App\Platform\Files\FileStorage;
use App\Platform\Files\Models\StoredFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A member of staff's qualifications and documents (decision 101): added with a copy of the
 * certificate, verified with the original, and removed with a reason (never deleted; the file
 * stays). Not for a relieved member of staff, whose record no longer changes.
 */
final class SaveStaffRecords
{
    public function __construct(private readonly FileStorage $files) {}

    /** @param  array{kind: string, title: string, institution?: ?string, year?: ?int, hours?: ?string, file?: ?string}  $data */
    public function addQualification(Staff $staff, array $data, int $userId): StaffQualification
    {
        $this->assertWorking($staff);
        $file = ($data['file'] ?? null) === null ? null : $this->file((string) $data['file'], $userId);

        return DB::transaction(function () use ($staff, $data, $file) {
            $qualification = StaffQualification::query()->create([
                'staff_id' => $staff->id, 'kind' => $data['kind'], 'title' => $data['title'], 'institution' => $data['institution'] ?? null,
                'year' => $data['year'] ?? null, 'hours' => $data['kind'] === 'training' ? ($data['hours'] ?? null) : null, 'file_id' => $file?->id,
            ]);
            if ($file !== null) {
                $this->files->attach($file, $qualification);
            }

            return $qualification;
        });
    }

    /** @param  array{kind: string, title?: ?string, number?: ?string, expires_on?: ?string, file: string}  $data */
    public function addDocument(Staff $staff, array $data, int $userId): StaffDocument
    {
        $this->assertWorking($staff);
        $file = $this->file($data['file'], $userId);

        return DB::transaction(function () use ($staff, $data, $file) {
            $document = StaffDocument::query()->create([
                'staff_id' => $staff->id, 'kind' => $data['kind'], 'title' => $data['kind'] === 'other' ? ($data['title'] ?? null) : null,
                'number' => $data['number'] ?? null, 'expires_on' => $data['expires_on'] ?? null, 'file_id' => $file->id,
            ]);
            $this->files->attach($file, $document);
            // A police verification certificate is the date the school records as verified.
            if ($data['kind'] === 'police_verification' && $staff->police_verified_on === null) {
                $staff->police_verified_on = now('Asia/Kolkata')->startOfDay()->toImmutable();
                $staff->save();
            }

            return $document;
        });
    }

    public function verify(StaffQualification|StaffDocument $record, int $userId): StaffQualification|StaffDocument
    {
        $this->assertKept($record);
        if ($record->verified_at === null) {
            $record->forceFill(['verified_at' => now(), 'verified_by' => $userId])->save();
        }

        return $record;
    }

    public function remove(StaffQualification|StaffDocument $record, string $reason, int $userId): StaffQualification|StaffDocument
    {
        $this->assertKept($record);
        $record->forceFill(['removed_at' => now(), 'removed_by' => $userId, 'removed_reason' => $reason])->save();

        return $record;
    }

    private function file(string $ulid, int $userId): StoredFile
    {
        $file = StoredFile::query()->where('ulid', $ulid)->first();
        if ($file === null || $file->category !== StaffServiceProvider::DOCUMENT_FILES || ! $file->isUploaded()
            || $file->uploaded_by !== $userId || $file->owner_type !== null) {
            throw ValidationException::withMessages(['file' => __('staff.records.file_invalid')]);
        }

        return $file;
    }

    private function assertWorking(Staff $staff): void
    {
        if ($staff->status === StaffStatus::Relieved) {
            throw ValidationException::withMessages(['staff' => __('staff.relieved_unchanged', ['name' => $staff->full_name])]);
        }
    }

    private function assertKept(StaffQualification|StaffDocument $record): void
    {
        $this->assertWorking($record->staff);
        if ($record->removed_at !== null) {
            throw ValidationException::withMessages(['record' => __('staff.records.removed')]);
        }
    }
}
