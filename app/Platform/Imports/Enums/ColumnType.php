<?php

namespace App\Platform\Imports\Enums;

/** How an import column's values are read and checked (decision 84). */
enum ColumnType: string
{
    case Text = 'text';
    case Integer = 'integer';
    // Money and other amounts: a decimal string with at most two places, never a float.
    case Decimal = 'decimal';
    case Date = 'date';
    case Mobile = 'mobile';
    case Email = 'email';
    case YesNo = 'yes_no';
    case Choice = 'choice';
    // Matched by the importer against the school's own records (a class, a fee head).
    case Lookup = 'lookup';
}
