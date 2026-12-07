<?php

namespace App\Platform\Audit;

use App\Platform\Audit\Models\AuditLog;
use Carbon\CarbonImmutable;

/**
 * Reads back what the audit log kept of a record's changes: for a register that prints each
 * correction as a dated amendment rather than only the value as it is now (decision 109).
 */
final class AuditTrail
{
    /**
     * Each change to these fields of these records after they were made, oldest first, with the
     * reason given; values as they were stored (IDs, dates, enum values, JSON text).
     *
     * @param  string  $subjectType  as the audit log names the record (`student`)
     * @param  list<int>  $ids
     * @param  list<string>  $fields
     * @return array<int, list<array{at: CarbonImmutable, field: string, from: mixed, to: mixed, reason: ?string}>> by record ID
     */
    public function fieldChanges(string $subjectType, array $ids, array $fields): array
    {
        $changes = [];

        foreach (array_chunk($ids, 1000) as $chunk) {
            $entries = AuditLog::query()->where('subject_type', $subjectType)->whereIn('subject_id', $chunk)
                ->where('event', "{$subjectType}.updated")->orderBy('occurred_at')->orderBy('id')->get();

            foreach ($entries as $entry) {
                $old = $entry->old_values ?? [];
                $new = $entry->new_values ?? [];
                foreach ($fields as $field) {
                    if (array_key_exists($field, $new)) {
                        $changes[(int) $entry->subject_id][] = ['at' => $entry->occurred_at, 'field' => $field, 'from' => $old[$field] ?? null, 'to' => $new[$field], 'reason' => $entry->reason];
                    }
                }
            }
        }

        return $changes;
    }
}
