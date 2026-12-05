<?php

namespace App\Platform\CustomFields;

use App\Platform\CustomFields\Contracts\HasCustomFieldValues;
use Illuminate\Database\Eloquent\Model;

/**
 * A kind of record that takes custom fields, such as students or staff. Modules
 * register theirs with CustomFields::entity() in their own provider.
 */
final readonly class CustomFieldEntity
{
    /**
     * @param  string  $key  e.g. "student"; also the value of the definitions' `entity` column
     * @param  class-string<Model&HasCustomFieldValues>  $model  its table needs a nullable jsonb `custom_fields` column
     * @param  string  $label  a translation key, e.g. "students.title"
     * @param  string  $viewPermission  who sees these records, and so reads the field definitions
     * @param  string  $editPermission  who fills fields in, and so may upload files for them
     * @param  string  $sensitivePermission  who sees values of fields marked sensitive
     */
    public function __construct(
        public string $key,
        public string $model,
        public string $label,
        public string $viewPermission,
        public string $editPermission,
        public string $sensitivePermission,
    ) {}

    /** The file category that file fields of this entity accept. */
    public function fileCategory(): string
    {
        return 'custom_fields.'.$this->key;
    }
}
