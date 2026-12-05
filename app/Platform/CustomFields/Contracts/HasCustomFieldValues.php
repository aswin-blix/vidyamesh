<?php

namespace App\Platform\CustomFields\Contracts;

/** A model whose `custom_fields` column holds values for its school's custom fields. */
interface HasCustomFieldValues
{
    /** The registered entity key, e.g. "student". */
    public function customFieldEntity(): string;
}
