<?php

namespace Tests\Support;

use App\Platform\Audit\Concerns\Auditable;

/** A probe note whose changes are written to the audit log; its body counts as sensitive. */
class AuditedNote extends ProbeNote
{
    use Auditable;

    protected $table = 'probe_notes';

    /** @var list<string> */
    private array $sensitive = [];

    /** @return list<string> */
    protected function auditedFields(): array
    {
        return ['body'];
    }

    /** @return list<string> */
    protected function auditedSensitiveFields(): array
    {
        return $this->sensitive;
    }

    public function auditSubjectType(): string
    {
        return 'probe_note';
    }

    /** @param list<string> $fields */
    public function withSensitive(array $fields): static
    {
        $this->sensitive = $fields;

        return $this;
    }
}
