<?php

namespace App\Platform\Imports\Files;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

/**
 * One sheet to write: rows as given. Text stays text, so a mobile number or an admission
 * number keeps its leading zero and is never turned into 9.87E+9.
 */
final class Sheet extends DefaultValueBinder implements FromArray, WithCustomValueBinder, WithTitle
{
    /** @param  array<int, array<int, mixed>>  $rows */
    public function __construct(private readonly string $title, private readonly array $rows) {}

    public function array(): array
    {
        return $this->rows;
    }

    public function title(): string
    {
        return mb_substr($this->title, 0, 31);
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }
}
