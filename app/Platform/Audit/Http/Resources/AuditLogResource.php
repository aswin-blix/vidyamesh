<?php

namespace App\Platform\Audit\Http\Resources;

use App\Platform\Audit\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property AuditLog $resource */
class AuditLogResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $entry = $this->resource;

        return [
            'id' => $entry->ulid,
            'event' => $entry->event,
            'occurred_at' => $entry->occurred_at->toIso8601ZuluString(),
            'user' => $entry->user === null ? null : ['id' => $entry->user->ulid, 'name' => $entry->user->name],
            'impersonator' => $entry->impersonator === null ? null : ['id' => $entry->impersonator->ulid, 'name' => $entry->impersonator->name],
            'school' => $entry->school === null ? null : ['id' => $entry->school->ulid, 'name' => $entry->school->name],
            'subject_type' => $entry->subject_type,
            'subject_label' => $entry->subject_label,
            'old_values' => $entry->old_values,
            'new_values' => $entry->new_values,
            'reason' => $entry->reason,
            'ip' => $entry->ip,
            'request_id' => $entry->request_id,
        ];
    }
}
