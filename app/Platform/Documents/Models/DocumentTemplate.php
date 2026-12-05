<?php

namespace App\Platform\Documents\Models;

use App\Platform\Audit\Concerns\Auditable;
use App\Platform\Documents\Paper;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One published version of a school's template for a document type and language. A version
 * is never changed once saved (the database refuses it); publishing makes a new one active.
 *
 * @property int $id
 * @property string $ulid
 * @property string $type_key
 * @property string $language
 * @property string $name
 * @property string $html
 * @property ?string $css
 * @property array{size?: string, orientation?: string, margin_mm?: int} $paper
 * @property int $version
 * @property bool $is_active
 * @property ?int $created_by
 * @property Carbon $created_at
 */
class DocumentTemplate extends Model implements TenantOwnedModel
{
    use Auditable;
    use BelongsToSchool;
    use HasPublicId;

    protected $fillable = ['type_key', 'language', 'name', 'html', 'css', 'paper', 'version', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return ['paper' => 'array', 'version' => 'integer', 'is_active' => 'boolean'];
    }

    public function paperSettings(): Paper
    {
        return Paper::fromArray($this->paper);
    }

    public function auditSubjectType(): string
    {
        return 'document_template';
    }

    public function auditLabel(): ?string
    {
        return "{$this->type_key} ({$this->language}) v{$this->version}";
    }

    /** @return list<string> */
    protected function auditedFields(): array
    {
        return ['name', 'version', 'is_active'];
    }
}
