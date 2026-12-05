<?php

namespace App\Platform\CustomFields\Concerns;

use App\Platform\CustomFields\CustomFields;
use App\Platform\CustomFields\Enums\FieldType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Custom field values on a model (decision 64). The model implements HasCustomFieldValues
 * and its table has a nullable jsonb `custom_fields` column. Values are checked against
 * the school's definitions on every save; a failure throws a ValidationException whose
 * keys are `custom_fields.{key}`.
 *
 * Fill from a form with fillCustomFields(), which keeps what the form could not show.
 *
 * @mixin Model
 */
trait HasCustomFields
{
    public static function bootHasCustomFields(): void
    {
        static::saving(static fn (self $model) => app(CustomFields::class)->prepare($model));
        static::saved(static fn (self $model) => app(CustomFields::class)->attachFiles($model));
    }

    public function initializeHasCustomFields(): void
    {
        $this->mergeCasts(['custom_fields' => 'array']);
    }

    /**
     * Apply values from a form over the stored ones. A key sent as null or empty clears that
     * field. Sensitive fields are changed only by someone allowed to see them; anyone else's
     * form never had them, so they are kept as they were.
     *
     * @param  array<string, mixed>  $given
     */
    public function fillCustomFields(array $given, ?bool $withSensitive = null): static
    {
        $service = app(CustomFields::class);
        $withSensitive ??= $service->maySeeSensitive($this->customFieldEntity());
        $hidden = $withSensitive ? [] : $service->sensitiveKeys($this->customFieldEntity());
        $values = CustomFields::decode($this->getAttributes()['custom_fields'] ?? null);

        foreach ($given as $key => $value) {
            if (! in_array($key, $hidden, true)) {
                $values[$key] = $value;
            }
        }

        $this->setAttribute('custom_fields', $values);

        return $this;
    }

    /** @return array<string, mixed> values for display, leaving out sensitive ones unless allowed */
    public function customFieldValues(?bool $withSensitive = null): array
    {
        $service = app(CustomFields::class);

        return $service->visibleValues($this, $withSensitive ?? $service->maySeeSensitive($this->customFieldEntity()));
    }

    /**
     * Records whose field holds a value: equal for most types, one of the chosen for multiple choice.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeWhereCustomField(Builder $query, string $key, string|bool $value): Builder
    {
        $field = app(CustomFields::class)->definitions($this->customFieldEntity(), withArchived: true)->firstWhere('key', $key)
            ?? throw new InvalidArgumentException("No custom field [{$key}] here.");
        $column = 'custom_fields->'.$field->key;

        return match ($field->type) {
            FieldType::MultiChoice => $query->whereJsonContains($column, $value),
            FieldType::YesNo => $query->where($column, (bool) $value),
            default => $query->where($column, (string) $value),
        };
    }
}
