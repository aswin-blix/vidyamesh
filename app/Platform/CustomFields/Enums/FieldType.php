<?php

namespace App\Platform\CustomFields\Enums;

enum FieldType: string
{
    case Text = 'text';
    case LongText = 'long_text';
    case Number = 'number';
    case Date = 'date';
    case Choice = 'choice';
    case MultiChoice = 'multi_choice';
    case YesNo = 'yes_no';
    case File = 'file';

    public function hasOptions(): bool
    {
        return $this === self::Choice || $this === self::MultiChoice;
    }
}
