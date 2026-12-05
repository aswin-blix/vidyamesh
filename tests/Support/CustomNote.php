<?php

namespace Tests\Support;

use App\Platform\Audit\Concerns\Auditable;
use App\Platform\CustomFields\Concerns\HasCustomFields;
use App\Platform\CustomFields\Contracts\HasCustomFieldValues;

/**
 * A probe note that takes custom fields, standing in for students or staff until those exist.
 *
 * @property ?array<string, mixed> $custom_fields
 */
class CustomNote extends ProbeNote implements HasCustomFieldValues
{
    use Auditable;
    use HasCustomFields;

    protected $table = 'probe_notes';

    protected $fillable = ['body', 'custom_fields'];

    public function customFieldEntity(): string
    {
        return 'probe_note';
    }

    public function auditSubjectType(): string
    {
        return 'probe_note';
    }

    /** @return list<string> */
    protected function auditedFields(): array
    {
        return ['body', 'custom_fields'];
    }
}
