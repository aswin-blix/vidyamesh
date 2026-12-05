<?php

namespace App\Platform\CustomFields\Http\Resources;

use App\Platform\CustomFields\Models\CustomFieldDefinition;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A field's definition with what a form needs to draw it. `in_use` (whether any record
 * holds a value, which fixes the key and type) is given only to people who manage fields.
 *
 * @mixin CustomFieldDefinition
 */
class CustomFieldResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'entity' => $this->entity,
            'key' => $this->key,
            'label' => $this->label,
            'label_local' => $this->label_local,
            'type' => $this->type->value,
            'options' => $this->options,
            'is_required' => $this->is_required,
            'show_in_list' => $this->show_in_list,
            'is_sensitive' => $this->is_sensitive,
            'sort_order' => $this->sort_order,
            'archived' => $this->isArchived(),
            'in_use' => $this->when($this->resource->offsetExists('in_use'), fn () => (bool) $this->resource->getAttribute('in_use')),
        ];
    }
}
