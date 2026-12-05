<?php

namespace App\Platform\Audit\Concerns;

use App\Platform\Audit\AuditLogger;
use App\Platform\CustomFields\Contracts\HasCustomFieldValues;
use App\Platform\CustomFields\CustomFields;
use Illuminate\Database\Eloquent\Model;

/**
 * Writes an audit entry when the model is created, changed or deleted.
 *
 * The model lists what to track, and which of those are sensitive:
 *
 *   protected function auditedFields(): array { return ['name', 'mobile', 'aadhaar']; }
 *   protected function auditedSensitiveFields(): array { return ['aadhaar']; }  // logged as changed, values hidden
 *
 * Financial, academic, permission and personal-data models always use it
 * (docs/architecture/11, section 10).
 *
 * @mixin Model
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(static fn (self $model) => $model->writeAudit('created'));
        static::updated(static fn (self $model) => $model->writeAudit('updated'));
        static::deleted(static fn (self $model) => $model->writeAudit('deleted'));
    }

    /** @return list<string> the attributes whose changes are logged */
    protected function auditedFields(): array
    {
        return [];
    }

    /** @return list<string> tracked attributes logged as changed, without their values */
    protected function auditedSensitiveFields(): array
    {
        return [];
    }

    /** What the log shows as the record's name. */
    public function auditLabel(): ?string
    {
        foreach (['name', 'title', 'number'] as $attribute) {
            if (is_string($value = $this->getAttribute($attribute)) && $value !== '') {
                return $value;
            }
        }

        return null;
    }

    protected function writeAudit(string $action): void
    {
        $tracked = $this->auditedFields();
        $sensitive = $this->auditedSensitiveFields();

        $raw = $this->getAttributes();
        $old = null;
        $new = null;

        if ($action === 'created') {
            $new = array_intersect_key($raw, array_flip($tracked));
        } elseif ($action === 'deleted') {
            $old = array_intersect_key($raw, array_flip($tracked));
        } else {
            $changed = array_intersect(array_keys($this->getChanges()), $tracked);

            if ($changed === []) {
                return;
            }

            foreach ($changed as $key) {
                $old[$key] = $this->getRawOriginal($key);
                $new[$key] = $raw[$key] ?? null;
            }
        }

        if ($this instanceof HasCustomFieldValues && in_array('custom_fields', $tracked, true)) {
            [$old, $new, $sensitive] = $this->expandCustomFields($this->customFieldEntity(), $old, $new, $sensitive);

            if ($action === 'updated' && $old === [] && $new === []) {
                return;
            }
        }

        app(AuditLogger::class)->record(
            event: AuditLogger::subjectType($this).'.'.$action,
            subject: $this,
            old: $old,
            new: $new,
            sensitive: $sensitive,
            label: $this->auditLabel(),
        );
    }

    /**
     * Log each custom field as `custom_fields.{key}`, only the ones that changed, and hide
     * the values of sensitive fields (docs/architecture/11, section 2).
     *
     * @param  ?array<string, mixed>  $old
     * @param  ?array<string, mixed>  $new
     * @param  list<string>  $sensitive
     * @return array{0: ?array<string, mixed>, 1: ?array<string, mixed>, 2: list<string>}
     */
    private function expandCustomFields(string $entity, ?array $old, ?array $new, array $sensitive): array
    {
        $before = null;
        $after = null;
        if ($old !== null) {
            $before = CustomFields::decode($old['custom_fields'] ?? null);
            unset($old['custom_fields']);
        }
        if ($new !== null) {
            $after = CustomFields::decode($new['custom_fields'] ?? null);
            unset($new['custom_fields']);
        }

        foreach (array_unique([...array_keys($before ?? []), ...array_keys($after ?? [])]) as $key) {
            if ($before !== null && $after !== null && ($before[$key] ?? null) == ($after[$key] ?? null)) {
                continue;
            }
            if ($before !== null) {
                $old["custom_fields.{$key}"] = $before[$key] ?? null;
            }
            if ($after !== null) {
                $new["custom_fields.{$key}"] = $after[$key] ?? null;
            }
        }

        foreach (app(CustomFields::class)->sensitiveKeys($entity) as $key) {
            $sensitive[] = "custom_fields.{$key}";
        }

        return [$old, $new, $sensitive];
    }
}
