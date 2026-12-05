<?php

namespace App\Modules\SchoolSetup\Actions;

use App\Platform\Audit\AuditLogger;
use App\Platform\Tenancy\Models\School;
use App\Platform\Tenancy\Models\State;

/** Saves the school's own profile and logs what changed (decision 78). */
final class UpdateSchoolProfile
{
    public const FIELDS = ['name', 'name_local', 'board', 'institution_type', 'medium', 'affiliation_no', 'udise_code', 'address', 'city', 'state_id', 'pin_code', 'phone', 'email'];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @param  array<string, mixed>  $data  validated; `state` is a GST state code */
    public function handle(School $school, array $data): School
    {
        $data['state_id'] = isset($data['state']) ? State::query()->where('gst_code', $data['state'])->value('id') : null;
        unset($data['state']);

        $old = $this->values($school);
        $school->fill(array_intersect_key($data, array_flip(self::FIELDS)));

        if (! $school->isDirty()) {
            return $school;
        }

        $school->save();
        $new = $this->values($school);
        $changed = array_keys(array_diff_assoc(array_map('strval', $new), array_map('strval', $old)));

        $this->audit->record('school.profile_updated', $school,
            array_intersect_key($old, array_flip($changed)), array_intersect_key($new, array_flip($changed)), label: $school->name);

        return $school;
    }

    /** @return array<string, ?string> */
    private function values(School $school): array
    {
        $values = [];
        foreach (self::FIELDS as $field) {
            $values[$field] = match ($field) {
                'board' => $school->board?->value,
                'state_id' => $school->state_id === null ? null : State::query()->whereKey($school->state_id)->value('name'),
                default => $school->getAttribute($field) === null ? null : (string) $school->getAttribute($field),
            };
        }
        $values['state'] = $values['state_id'];
        unset($values['state_id']);

        return $values;
    }
}
