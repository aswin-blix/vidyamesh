<?php

namespace App\Platform\CustomFields;

use App\Platform\CustomFields\Enums\FieldType;
use App\Platform\CustomFields\Models\CustomFieldDefinition;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Adding, changing, removing and ordering a school's custom fields. Each change is
 * audited by the model. Rules: at most 50 active fields per entity; a key, a type and
 * existing choices are fixed once any record holds a value; removing archives.
 */
final class FieldDefinitions
{
    public function __construct(private readonly CustomFields $fields) {}

    /** @param array{key: string, label: string, label_local?: ?string, type: string, options?: ?list<array{value?: ?string, label: string, label_local?: ?string}>, is_required?: bool, show_in_list?: bool, is_sensitive?: bool} $data */
    public function create(string $entity, array $data): CustomFieldDefinition
    {
        return DB::transaction(function () use ($entity, $data) {
            $this->lockEntity($entity);
            $this->assertRoom($entity);

            if (CustomFieldDefinition::query()->where('entity', $entity)->where('key', $data['key'])->exists()) {
                throw ValidationException::withMessages(['key' => __('custom_fields.key_taken')]);
            }

            $type = FieldType::from($data['type']);

            return CustomFieldDefinition::query()->create([
                'entity' => $entity,
                'key' => $data['key'],
                'label' => $data['label'],
                'label_local' => $data['label_local'] ?? null,
                'type' => $type,
                'options' => $type->hasOptions() ? $this->options($data['options'] ?? []) : null,
                'is_required' => (bool) ($data['is_required'] ?? false),
                'show_in_list' => (bool) ($data['show_in_list'] ?? false),
                'is_sensitive' => (bool) ($data['is_sensitive'] ?? false),
                'sort_order' => (int) CustomFieldDefinition::query()->where('entity', $entity)->max('sort_order') + 1,
            ]);
        });
    }

    /** @param array{key: string, label: string, label_local?: ?string, type: string, options?: ?list<array{value?: ?string, label: string, label_local?: ?string}>, is_required?: bool, show_in_list?: bool, is_sensitive?: bool} $data */
    public function update(CustomFieldDefinition $field, array $data): CustomFieldDefinition
    {
        return DB::transaction(function () use ($field, $data) {
            $field = CustomFieldDefinition::query()->whereKey($field->id)->lockForUpdate()->firstOrFail();
            $type = FieldType::from($data['type']);
            if (($data['key'] !== $field->key || $type !== $field->type) && $this->fields->inUse($field)) {
                throw ValidationException::withMessages([$data['key'] !== $field->key ? 'key' : 'type' => __('custom_fields.fixed_once_used')]);
            }

            if ($data['key'] !== $field->key && CustomFieldDefinition::query()->where('entity', $field->entity)->where('key', $data['key'])->exists()) {
                throw ValidationException::withMessages(['key' => __('custom_fields.key_taken')]);
            }

            $options = null;

            if ($type->hasOptions()) {
                $options = $this->options($data['options'] ?? [], $type === $field->type ? ($field->options ?? []) : []);
                $kept = array_map(fn (array $option) => $option['value'], $options);
                foreach ($type === $field->type ? array_diff($field->optionValues(), $kept) : [] as $removed) {
                    if ($this->fields->optionInUse($field, $removed)) {
                        $label = collect($field->options ?? [])->firstWhere('value', $removed)['label'] ?? $removed;
                        throw ValidationException::withMessages(['options' => __('custom_fields.option_in_use', ['option' => $label])]);
                    }
                }
            }

            $field->forceFill([
                'key' => $data['key'],
                'label' => $data['label'],
                'label_local' => $data['label_local'] ?? null,
                'type' => $type,
                'options' => $options,
                'is_required' => (bool) ($data['is_required'] ?? false),
                'show_in_list' => (bool) ($data['show_in_list'] ?? false),
                'is_sensitive' => (bool) ($data['is_sensitive'] ?? false),
            ])->save();

            return $field;
        });
    }

    public function archive(CustomFieldDefinition $field): CustomFieldDefinition
    {
        if (! $field->isArchived()) {
            $field->forceFill(['archived_at' => CarbonImmutable::now()])->save();
        }

        return $field;
    }

    public function restore(CustomFieldDefinition $field): CustomFieldDefinition
    {
        return DB::transaction(function () use ($field) {
            $this->lockEntity($field->entity);

            if ($field->isArchived()) {
                $this->assertRoom($field->entity);
                $field->forceFill(['archived_at' => null])->save();
            }

            return $field;
        });
    }

    /** @param list<string> $ulids the entity's active fields, in the new order */
    public function reorder(string $entity, array $ulids): void
    {
        DB::transaction(function () use ($entity, $ulids) {
            $this->lockEntity($entity);
            $fields = $this->fields->definitions($entity)->keyBy('ulid');

            if (count($ulids) !== $fields->count() || array_diff($ulids, $fields->keys()->all()) !== []) {
                throw ValidationException::withMessages(['fields' => __('custom_fields.order_mismatch')]);
            }

            foreach ($ulids as $position => $ulid) {
                $field = $fields->get($ulid);
                if ($field !== null && $field->sort_order !== $position + 1) {
                    // Order alone is not audited; it changes nothing that is recorded.
                    CustomFieldDefinition::withoutEvents(fn () => $field->forceFill(['sort_order' => $position + 1])->save());
                }
            }
        });
    }

    /** Two admins adding fields at once must not pass the limit together. */
    private function lockEntity(string $entity): void
    {
        CustomFieldDefinition::query()->where('entity', $entity)->lockForUpdate()->pluck('id');
    }

    private function assertRoom(string $entity): void
    {
        if (CustomFieldDefinition::query()->where('entity', $entity)->active()->count() >= CustomFields::LIMIT) {
            throw ValidationException::withMessages(['entity' => __('custom_fields.limit', ['limit' => CustomFields::LIMIT])]);
        }
    }

    /**
     * Choices with stable values. A new choice gets its value from its label; one sent
     * with a value keeps it, so relabelling never changes what records hold.
     *
     * @param  list<array{value?: ?string, label: string, label_local?: ?string}>  $given
     * @param  list<array{value: string, label: string, label_local: ?string}>  $existing
     * @return list<array{value: string, label: string, label_local: ?string}>
     */
    private function options(array $given, array $existing = []): array
    {
        $known = array_map(fn (array $option) => $option['value'], $existing);
        $options = [];
        $used = [];

        foreach ($given as $index => $option) {
            $value = $option['value'] ?? null;

            if ($value === null || $value === '') {
                $base = Str::of(Str::ascii($option['label']))->lower()->replaceMatches('/[^a-z0-9]+/', '_')->trim('_')->limit(36, '')->toString();
                $base = $base === '' ? 'option' : $base;
                $value = $base;
                for ($n = 2; in_array($value, $used, true) || in_array($value, $known, true); $n++) {
                    $value = "{$base}_{$n}";
                }
            } elseif (in_array($value, $used, true)) {
                throw ValidationException::withMessages(["options.{$index}.value" => __('custom_fields.option_repeated')]);
            }

            $used[] = $value;
            $options[] = ['value' => $value, 'label' => trim($option['label']), 'label_local' => isset($option['label_local']) && trim($option['label_local']) !== '' ? trim($option['label_local']) : null];
        }

        if ($options === []) {
            throw ValidationException::withMessages(['options' => __('custom_fields.options_needed')]);
        }

        return $options;
    }
}
