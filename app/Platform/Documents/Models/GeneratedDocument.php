<?php

namespace App\Platform\Documents\Models;

use App\Platform\Audit\Concerns\Auditable;
use App\Platform\Files\Models\StoredFile;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A document the school issued: which template drew it, the data printed on it, and the code
 * anyone can check it with. It is never edited or deleted; a wrong one is cancelled.
 *
 * @property int $id
 * @property string $ulid
 * @property string $type_key
 * @property ?int $document_template_id
 * @property int $template_version
 * @property string $language
 * @property string $subject_type
 * @property int $subject_id
 * @property string $document_no
 * @property string $holder_name
 * @property string $verification_code
 * @property ?int $file_id
 * @property array<string, mixed> $data_snapshot
 * @property string $status
 * @property ?string $cancel_reason
 * @property ?int $cancelled_by
 * @property ?Carbon $cancelled_at
 * @property int $issued_by
 * @property Carbon $issued_at
 * @property-read ?DocumentTemplate $template
 * @property-read ?StoredFile $file
 */
class GeneratedDocument extends Model implements TenantOwnedModel
{
    use Auditable;
    use BelongsToSchool;
    use HasPublicId;

    public const ISSUED = 'issued';

    public const CANCELLED = 'cancelled';

    protected $fillable = [
        'type_key', 'document_template_id', 'template_version', 'language', 'subject_type', 'subject_id',
        'document_no', 'holder_name', 'verification_code', 'data_snapshot', 'status', 'issued_by', 'issued_at',
    ];

    protected function casts(): array
    {
        return [
            'data_snapshot' => 'array',
            'template_version' => 'integer',
            'subject_id' => 'integer',
            'issued_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<DocumentTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(DocumentTemplate::class, 'document_template_id');
    }

    /** @return BelongsTo<StoredFile, $this> */
    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }

    public function isCancelled(): bool
    {
        return $this->status === self::CANCELLED;
    }

    public function auditSubjectType(): string
    {
        return 'generated_document';
    }

    public function auditLabel(): ?string
    {
        return "{$this->type_key} {$this->document_no}";
    }

    /** @return list<string> */
    protected function auditedFields(): array
    {
        return ['document_no', 'holder_name', 'status', 'cancel_reason'];
    }
}
