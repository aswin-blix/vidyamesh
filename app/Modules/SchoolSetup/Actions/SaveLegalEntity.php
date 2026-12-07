<?php

namespace App\Modules\SchoolSetup\Actions;

use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Platform\Audit\AuditLogger;
use App\Support\IndianIds;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Adds or changes a legal entity and logs what changed, with the PAN masked (decision 79). */
final class SaveLegalEntity
{
    private const FIELDS = ['name', 'kind', 'pan', 'tan', 'gstin', 'registration_no', 'address', 'accounting_basis', 'books_start_on', 'is_active'];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @param  array<string, mixed>  $data  validated */
    public function handle(?LegalEntity $entity, array $data): LegalEntity
    {
        $adding = $entity === null;
        $entity ??= new LegalEntity(['is_active' => true]);

        // The PAN is never shown, so a form that leaves it out keeps the saved one; a GSTIN carries it.
        if (! isset($data['pan']) || $data['pan'] === '') {
            unset($data['pan']);
            if (is_string($data['gstin'] ?? null) && ($adding || $entity->pan === null)) {
                $data['pan'] = IndianIds::gstinPan($data['gstin']);
            }
        }
        if (! $adding && isset($data['gstin']) && is_string($data['gstin']) && ! isset($data['pan']) && $entity->pan !== null
            && IndianIds::gstinPan($data['gstin']) !== $entity->pan) {
            throw ValidationException::withMessages(['gstin' => __('school_setup.gstin_pan_mismatch')]);
        }

        $old = $adding ? null : $this->values($entity);
        $entity->fill(array_intersect_key($data, array_flip(self::FIELDS)));

        if (! $adding && ! $entity->isDirty()) {
            return $entity;
        }

        try {
            DB::transaction(fn () => $entity->save());
        } catch (UniqueConstraintViolationException $e) {
            $field = str_contains($e->getMessage(), 'legal_entities_gstin_unique') ? 'gstin' : 'name';
            throw ValidationException::withMessages([$field => __("school_setup.entity_{$field}_taken")]);
        } catch (QueryException $e) {
            // The books keep their basis for a year with entries, and their start once posted to (decision 110).
            if (preg_match('/books_in_use: (accounting_basis|books_start_on)/', $e->getMessage(), $m) === 1) {
                throw ValidationException::withMessages([$m[1] => __("school_setup.books_in_use.{$m[1]}")]);
            }
            throw $e;
        }

        $new = $this->values($entity);
        if ($adding) {
            $this->audit->record('school.legal_entity_added', $entity, null, array_filter($new, fn ($v) => $v !== null), label: $entity->name);
        } else {
            $changed = array_keys(array_diff_assoc(array_map('strval', $new), array_map('strval', (array) $old)));
            $this->audit->record('school.legal_entity_updated', $entity,
                array_intersect_key((array) $old, array_flip($changed)), array_intersect_key($new, array_flip($changed)), label: $entity->name);
        }

        return $entity;
    }

    /** @return array<string, ?string> */
    private function values(LegalEntity $entity): array
    {
        return [
            'name' => $entity->name,
            'kind' => $entity->kind->value,
            'pan' => IndianIds::maskPan($entity->pan),
            'tan' => $entity->tan,
            'gstin' => $entity->gstin,
            'registration_no' => $entity->registration_no,
            'address' => $entity->address,
            'accounting_basis' => $entity->accounting_basis?->value,
            'books_start_on' => $entity->books_start_on?->toDateString(),
            'is_active' => $entity->is_active ? 'yes' : 'no',
        ];
    }
}
