<?php

namespace App\Platform\Imports\Files;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/** Several sheets in one file. */
final readonly class Workbook implements Export, WithMultipleSheets
{
    /** @param  list<Sheet>  $sheets */
    public function __construct(private array $sheets) {}

    public function sheets(): array
    {
        return $this->sheets;
    }
}
