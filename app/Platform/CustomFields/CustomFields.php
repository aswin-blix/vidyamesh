<?php

namespace App\Platform\CustomFields;

use App\Platform\Access\PermissionResolver;
use App\Platform\CustomFields\Contracts\HasCustomFieldValues;
use App\Platform\CustomFields\Enums\FieldType;
use App\Platform\CustomFields\Models\CustomFieldDefinition;
use App\Platform\Files\Enums\ScanStatus;
use App\Platform\Files\FileCategories;
use App\Platform\Files\FileCategory;
use App\Platform\Files\FileStorage;
use App\Platform\Files\Models\StoredFile;
use App\Platform\Modules\Ownership;
use App\Platform\Tenancy\Tenancy;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * The extra fields schools add to entities (docs/architecture/11, section 2; decision 64).
 * Values live in the entity's own `custom_fields` jsonb column, keyed by field key, and are
 * checked against this school's definitions every time the record is saved.
 */
final class CustomFields
{
    /** Fields per entity per school, so forms stay usable. */
    public const LIMIT = 50;

    private const TEXT_MAX = 255;

    private const LONG_TEXT_MAX = 5000;

    /** A module's entities are left out and refused while the module is off (decision 80). */
    public const KIND = 'custom_field_entity';

    /** @var array<string, CustomFieldEntity> */
    private static array $entities = [];

    public function __construct(private readonly Tenancy $tenancy, private readonly FileStorage $files) {}

    /** What a file field accepts: documents and pictures, up to 5 MB. */
    public const FILE_TYPES = [
        'application/pdf' => ['pdf'],
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png' => ['png'],
        'image/webp' => ['webp'],
    ];

    public const FILE_MAX_BYTES = 5 * 1024 * 1024;

    /** Register an entity, and the file category its file fields upload into. */
    public static function entity(CustomFieldEntity $entity): void
    {
        self::$entities[$entity->key] = $entity;
        Ownership::record(self::KIND, $entity->key);
        FileCategories::define(new FileCategory($entity->fileCategory(), self::FILE_TYPES, self::FILE_MAX_BYTES, $entity->editPermission, thumbnails: true));
    }

    public static function entityDefinition(string $key): CustomFieldEntity
    {
        $entity = self::$entities[$key] ?? throw new InvalidArgumentException("No custom field entity [{$key}] is registered.");
        Ownership::require(self::KIND, $key);

        return $entity;
    }

    public static function has(string $key): bool
    {
        return isset(self::$entities[$key]) && Ownership::usable(self::KIND, $key);
    }

    /** @return array<string, CustomFieldEntity> */
    public static function entities(): array
    {
        return Ownership::only(self::KIND, self::$entities);
    }

    /**
     * This school's fields for an entity, in form order.
     *
     * @return Collection<int, CustomFieldDefinition>
     */
    public function definitions(string $entity, bool $withArchived = false): Collection
    {
        return CustomFieldDefinition::query()
            ->where('entity', $entity)
            ->when(! $withArchived, fn ($query) => $query->active())
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /** Whether any record of the entity holds a value for this field. */
    public function inUse(CustomFieldDefinition $field): bool
    {
        return self::entityDefinition($field->entity)->model::query()
            ->whereNotNull('custom_fields->'.$field->key)
            ->exists();
    }

    /** Whether any record holds this choice. */
    public function optionInUse(CustomFieldDefinition $field, string $value): bool
    {
        $query = self::entityDefinition($field->entity)->model::query();

        return ($field->type === FieldType::MultiChoice
            ? $query->whereJsonContains('custom_fields->'.$field->key, $value)
            : $query->where('custom_fields->'.$field->key, $value))->exists();
    }

    public function maySeeSensitive(string $entity): bool
    {
        // Sensitive fields (an Aadhaar number, for one) stay hidden from support signed in as someone (decision 76).
        if (app(Tenancy::class)->current()?->isImpersonated() === true) {
            return false;
        }

        return app(PermissionResolver::class)->has(self::entityDefinition($entity)->sensitivePermission);
    }

    /**
     * Check and tidy a record's values before it is saved. Called by HasCustomFields.
     *
     * @throws ValidationException
     */
    public function prepare(Model&HasCustomFieldValues $record): void
    {
        if ($record->exists && ! $record->isDirty('custom_fields')) {
            return;
        }

        $entity = self::entityDefinition($record->customFieldEntity());
        $fields = $this->definitions($entity->key, withArchived: true)->keyBy('key');
        $values = self::decode($record->getAttributes()['custom_fields'] ?? null);
        $original = $record->exists ? self::decode($record->getRawOriginal('custom_fields')) : [];
        $errors = [];
        $clean = [];

        foreach ($values as $key => $value) {
            $key = (string) $key;
            $field = $fields->get($key);

            if (self::isEmpty($value)) {
                continue;
            }

            if ($field === null) {
                $errors["custom_fields.{$key}"] = __('custom_fields.unknown_field');

                continue;
            }

            // A removed field keeps what it held, but takes nothing new.
            if ($field->isArchived()) {
                if (($original[$key] ?? null) !== $value) {
                    $errors["custom_fields.{$key}"] = __('custom_fields.field_removed', ['field' => $field->label]);
                } else {
                    $clean[$key] = $value;
                }

                continue;
            }

            try {
                $clean[$key] = $this->normalize($field, $value, $entity, $record, $original[$key] ?? null);
            } catch (InvalidArgumentException $invalid) {
                $errors["custom_fields.{$key}"] = $invalid->getMessage();
            }
        }

        // Values of removed fields stay even when a form, which no longer shows them, leaves them out.
        foreach ($fields as $key => $field) {
            if ($field->isArchived() && ! array_key_exists((string) $key, $values) && ! self::isEmpty($original[$key] ?? null)) {
                $clean[(string) $key] = $original[$key];
            }
        }

        // Required on new records; on older ones, a value once given cannot be cleared.
        foreach ($fields as $field) {
            if ($field->is_required && ! $field->isArchived() && ! array_key_exists($field->key, $clean) && ! isset($errors["custom_fields.{$field->key}"])
                && (! $record->exists || ! self::isEmpty($original[$field->key] ?? null))) {
                $errors["custom_fields.{$field->key}"] = __('custom_fields.required', ['field' => $field->label]);
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $record->setAttribute('custom_fields', $clean === [] ? null : $clean);
    }

    /** Attach newly given files to the record once it has an ID. Called by HasCustomFields. */
    public function attachFiles(Model&HasCustomFieldValues $record): void
    {
        $values = self::decode($record->getAttributes()['custom_fields'] ?? null);
        $ulids = $this->definitions($record->customFieldEntity())
            ->filter(fn (CustomFieldDefinition $field) => $field->type === FieldType::File && is_string($values[$field->key] ?? null))
            ->map(fn (CustomFieldDefinition $field) => $values[$field->key])
            ->values()
            ->all();

        if ($ulids === []) {
            return;
        }

        StoredFile::query()->whereIn('ulid', $ulids)->whereNull('owner_id')->get()
            ->each(fn (StoredFile $file) => $this->files->attach($file, $record));
    }

    /**
     * The record's values for display, in form order, without sensitive ones unless allowed.
     *
     * @return array<string, mixed>
     */
    public function visibleValues(Model&HasCustomFieldValues $record, bool $withSensitive): array
    {
        $values = self::decode($record->getAttributes()['custom_fields'] ?? null);
        $visible = [];

        foreach ($this->definitions($record->customFieldEntity(), withArchived: true) as $field) {
            if (array_key_exists($field->key, $values) && ($withSensitive || ! $field->is_sensitive)) {
                $visible[$field->key] = $values[$field->key];
            }
        }

        return $visible;
    }

    /**
     * Keys of this entity's sensitive fields, for the audit log.
     *
     * @return list<string>
     */
    public function sensitiveKeys(string $entity): array
    {
        return array_values($this->definitions($entity, withArchived: true)
            ->filter(fn (CustomFieldDefinition $field) => $field->is_sensitive)
            ->map(fn (CustomFieldDefinition $field) => $field->key)
            ->all());
    }

    /** @return array<string, mixed> */
    public static function decode(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }

        return is_array($raw) ? $raw : [];
    }

    private static function isEmpty(mixed $value): bool
    {
        return $value === null || $value === '' || $value === [];
    }

    /** @throws InvalidArgumentException with the message to show */
    private function normalize(CustomFieldDefinition $field, mixed $value, CustomFieldEntity $entity, Model $record, mixed $before): mixed
    {
        $invalid = fn (string $message, array $replace = []) => new InvalidArgumentException((string) __($message, ['field' => $field->label, ...$replace]));

        switch ($field->type) {
            case FieldType::Text:
            case FieldType::LongText:
                $max = $field->type === FieldType::Text ? self::TEXT_MAX : self::LONG_TEXT_MAX;
                if (! is_string($value)) {
                    throw $invalid('custom_fields.invalid.text');
                }
                $value = trim($value);
                if ($field->type === FieldType::Text && preg_match('/[\r\n]/', $value) === 1) {
                    throw $invalid('custom_fields.invalid.one_line');
                }
                if (mb_strlen($value) > $max) {
                    throw $invalid('custom_fields.invalid.too_long', ['max' => $max]);
                }

                return $value;

            case FieldType::Number:
                if (! is_int($value) && ! (is_string($value) && preg_match('/^-?\d+(\.\d+)?$/', trim($value)) === 1)) {
                    throw $invalid('custom_fields.invalid.number');
                }
                try {
                    $number = BigDecimal::of(trim((string) $value))->strippedOfTrailingZeros();
                } catch (MathException) {
                    throw $invalid('custom_fields.invalid.number');
                }
                if ($number->getScale() > 4 || $number->abs()->isGreaterThanOrEqualTo('1000000000000')) {
                    throw $invalid('custom_fields.invalid.number_range');
                }

                return (string) $number;

            case FieldType::Date:
                if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1
                    || CarbonImmutable::createFromFormat('!Y-m-d', $value)?->format('Y-m-d') !== $value) {
                    throw $invalid('custom_fields.invalid.date');
                }

                return $value;

            case FieldType::YesNo:
                if (! is_bool($value)) {
                    throw $invalid('custom_fields.invalid.yes_no');
                }

                return $value;

            case FieldType::Choice:
                if (! is_string($value) || ! in_array($value, $field->optionValues(), true)) {
                    throw $invalid('custom_fields.invalid.choice');
                }

                return $value;

            case FieldType::MultiChoice:
                if (! is_array($value) || ! array_is_list($value)) {
                    throw $invalid('custom_fields.invalid.choice');
                }
                foreach ($value as $item) {
                    if (! is_string($item) || ! in_array($item, $field->optionValues(), true)) {
                        throw $invalid('custom_fields.invalid.choice');
                    }
                }

                // Stored in the order the choices are listed, without repeats.
                return array_values(array_intersect($field->optionValues(), $value));

            case FieldType::File:
                if (! is_string($value)) {
                    throw $invalid('custom_fields.invalid.file');
                }
                if ($value === $before) {
                    return $value;
                }
                $file = StoredFile::query()->where('ulid', $value)->first();
                $mine = $file !== null && $file->owner_id === null && $file->uploaded_by === $this->tenancy->require()->userId;
                $alreadyHere = $file !== null && $record->exists && $file->owner_type === $record->getMorphClass() && $file->owner_id === $record->getKey();
                if ($file === null || $file->category !== $entity->fileCategory() || ! $file->isUploaded()
                    || $file->scan_status === ScanStatus::Infected || ! ($mine || $alreadyHere)) {
                    throw $invalid('custom_fields.invalid.file');
                }

                return $value;
        }
    }
}
