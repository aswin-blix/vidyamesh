<?php

namespace App\Platform\CustomFields\Models;

use App\Platform\Audit\Concerns\Auditable;
use App\Platform\CustomFields\Enums\FieldType;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One extra field a school adds to an entity. Archived, never deleted.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property string $entity
 * @property string $key
 * @property string $label
 * @property ?string $label_local
 * @property FieldType $type
 * @property ?list<array{value: string, label: string, label_local: ?string}> $options
 * @property bool $is_required
 * @property bool $show_in_list
 * @property bool $is_sensitive
 * @property int $sort_order
 * @property ?CarbonImmutable $archived_at
 */
class CustomFieldDefinition extends Model implements TenantOwnedModel
{
    use Auditable;
    use BelongsToSchool;
    use HasPublicId;

    protected $fillable = ['entity', 'key', 'label', 'label_local', 'type', 'options', 'is_required', 'show_in_list', 'is_sensitive', 'sort_order'];

    protected function casts(): array
    {
        return [
            'type' => FieldType::class,
            'options' => 'array',
            'is_required' => 'boolean',
            'show_in_list' => 'boolean',
            'is_sensitive' => 'boolean',
            'sort_order' => 'integer',
            'archived_at' => 'immutable_datetime',
        ];
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('archived_at');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /** @return list<string> */
    public function optionValues(): array
    {
        return array_map(fn (array $option) => $option['value'], $this->options ?? []);
    }

    public function auditSubjectType(): string
    {
        return 'custom_field';
    }

    public function auditLabel(): ?string
    {
        return $this->label;
    }

    /** @return list<string> */
    protected function auditedFields(): array
    {
        return ['entity', 'key', 'label', 'label_local', 'type', 'options', 'is_required', 'show_in_list', 'is_sensitive', 'archived_at'];
    }
}
