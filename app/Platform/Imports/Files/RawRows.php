<?php

namespace App\Platform\Imports\Files;

use Maatwebsite\Excel\Concerns\ToArray;

/** Reads a sheet as it is: no heading row, no formatting, dates as Excel serial numbers. */
final class RawRows implements ToArray
{
    public function array(array $array): void {}
}
