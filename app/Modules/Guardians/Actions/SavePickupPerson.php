<?php

namespace App\Modules\Guardians\Actions;

use App\Modules\Guardians\GuardiansServiceProvider;
use App\Modules\Guardians\Models\PickupPerson;
use App\Modules\Guardians\Support\MobileNumber;
use App\Modules\Students\Models\Student;
use App\Platform\Files\FileStorage;
use App\Platform\Files\Models\StoredFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Authorized pickup persons (decision 95): added with a photo, changed, and removed with a reason. */
final class SavePickupPerson
{
    public function __construct(private readonly FileStorage $files) {}

    /** @param  array<string, mixed>  $data  as PickupPersonRequest validates it */
    public function add(Student $student, array $data, int $userId): PickupPerson
    {
        $photo = $this->newPhoto($data, null, $userId);

        return DB::transaction(function () use ($student, $data, $photo) {
            $person = PickupPerson::query()->create(['student_id' => $student->id, ...$this->fields($data), 'photo_file_id' => $photo?->id]);
            if ($photo !== null) {
                $this->files->attach($photo, $person);
            }

            return $person;
        });
    }

    /** @param  array<string, mixed>  $data */
    public function update(PickupPerson $person, array $data, int $userId): PickupPerson
    {
        $this->assertKept($person);
        $person->loadMissing('photo');
        $photo = $this->newPhoto($data, $person->photo, $userId);

        return DB::transaction(function () use ($person, $data, $photo) {
            $person->fill($this->fields($data));
            if (($data['photo'] ?? null) === null) {
                $person->photo_file_id = null;
            } elseif ($photo !== null) {
                $person->photo_file_id = $photo->id;
                $this->files->attach($photo, $person);
            }
            $person->save();

            return $person;
        });
    }

    public function remove(PickupPerson $person, string $reason, int $userId): PickupPerson
    {
        $this->assertKept($person);
        $person->forceFill(['removed_at' => now(), 'removed_by' => $userId, 'removed_reason' => $reason])->save();

        return $person;
    }

    private function assertKept(PickupPerson $person): void
    {
        if ($person->removed_at !== null) {
            throw ValidationException::withMessages(['person' => __('guardians.pickup.removed')]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{name: string, relation: string, mobile: ?string, valid_until: ?string}
     */
    private function fields(array $data): array
    {
        return [
            'name' => (string) $data['name'], 'relation' => (string) $data['relation'],
            'mobile' => MobileNumber::normalize($data['mobile'] ?? null), 'valid_until' => $data['valid_until'] ?? null,
        ];
    }

    /**
     * A photo the form sent that the person does not have yet: uploaded by this person as a pickup
     * photo, confirmed and not used elsewhere. Null when nothing new was sent.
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
        if ($file === null || $file->category !== GuardiansServiceProvider::PICKUP_PHOTOS || ! $file->isUploaded()
            || $file->uploaded_by !== $userId || $file->owner_type !== null) {
            throw ValidationException::withMessages(['photo' => __('guardians.pickup.photo_invalid')]);
        }

        return $file;
    }
}
