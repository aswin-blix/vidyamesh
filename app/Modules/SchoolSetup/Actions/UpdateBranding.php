<?php

namespace App\Modules\SchoolSetup\Actions;

use App\Modules\SchoolSetup\Branding;
use App\Modules\SchoolSetup\SchoolSetupServiceProvider;
use App\Platform\Audit\AuditLogger;
use App\Platform\Files\FileStorage;
use App\Platform\Files\Models\StoredFile;
use App\Platform\Tenancy\Models\School;
use Illuminate\Validation\ValidationException;

/** Sets the school's pictures and accent colour (decision 78). */
final class UpdateBranding
{
    public function __construct(
        private readonly FileStorage $files,
        private readonly AuditLogger $audit,
    ) {}

    /** @param  array{logo?: ?string, letterhead?: ?string, signature?: ?string, stamp?: ?string, accent?: ?string}  $data  file public IDs */
    public function handle(School $school, array $data, int $userId): School
    {
        $old = $school->branding;
        $new = ['accent' => isset($data['accent']) ? strtolower($data['accent']) : null];

        if ($new['accent'] !== null && Branding::contrastOnWhite($new['accent']) < Branding::MIN_CONTRAST) {
            throw ValidationException::withMessages(['accent' => __('school_setup.accent_too_light')]);
        }

        foreach (Branding::PICTURES as $key) {
            $id = $data[$key] ?? null;
            if ($id === null) {
                $new[$key] = null;

                continue;
            }
            if ($id === ($old[$key] ?? null)) {
                $new[$key] = $id;

                continue;
            }

            // A new picture: one this person uploaded here for branding, and confirmed.
            $file = StoredFile::query()->where('ulid', $id)->first();
            if ($file === null || $file->category !== SchoolSetupServiceProvider::BRANDING_FILES || ! $file->isUploaded()
                || $file->uploaded_by !== $userId || $file->owner_type !== null) {
                throw ValidationException::withMessages([$key => __('school_setup.picture_invalid')]);
            }
            $this->files->attach($file, $school);
            $new[$key] = $id;
        }

        $school->branding = $new;
        if (! $school->isDirty('branding')) {
            return $school;
        }
        $school->save();

        $changed = array_keys(array_filter($new, fn ($value, $key) => ($old[$key] ?? null) !== $value, ARRAY_FILTER_USE_BOTH));
        $this->audit->record('school.branding_updated', $school,
            array_intersect_key(array_merge(array_fill_keys($changed, null), $old), array_flip($changed)),
            array_intersect_key($new, array_flip($changed)), label: $school->name);

        return $school;
    }
}
