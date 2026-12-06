<?php

namespace App\Platform\Imports\Files;

use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Excel;
use Throwable;

/** Reads uploaded spreadsheets and writes the engine's files (decision 84). */
final class Spreadsheets
{
    public const MAX_ROWS = 10_000;

    public function __construct(private readonly Excel $excel) {}

    /**
     * The first sheet's header row (the first row with anything in it) and the rows below it,
     * by header index, with their row numbers in the file. Rows with nothing in them are skipped.
     *
     * @return array{headers: list<string>, rows: array<int, array<int, mixed>>}
     */
    public function read(string $bytes, string $extension): array
    {
        $type = $extension === 'csv' ? Excel::CSV : Excel::XLSX;
        $path = tempnam(sys_get_temp_dir(), 'vm-import-').'.'.$extension;
        file_put_contents($path, $bytes);

        try {
            $sheets = $this->excel->toArray(new RawRows, $path, null, $type);
        } catch (Throwable) {
            throw ValidationException::withMessages(['file' => __('imports.file_unreadable')]);
        } finally {
            @unlink($path);
        }

        $headers = null;
        $rows = [];
        foreach ($sheets[0] ?? [] as $index => $cells) {
            $cells = array_values(array_map(fn ($c) => is_string($c) ? trim($c) : $c, (array) $cells));
            if (array_filter($cells, fn ($c) => $c !== null && $c !== '') === []) {
                continue;
            }
            if ($headers === null) {
                $headers = array_map(fn ($c) => (string) $c, $cells);

                continue;
            }
            if (count($rows) >= self::MAX_ROWS) {
                throw ValidationException::withMessages(['file' => __('imports.too_many_rows', ['max' => self::MAX_ROWS])]);
            }
            $rows[(int) $index + 1] = array_slice($cells, 0, count($headers));
        }

        // Trailing empty header cells are not columns.
        while ($headers !== null && $headers !== [] && end($headers) === '') {
            array_pop($headers);
        }
        if ($headers === null || $headers === []) {
            throw ValidationException::withMessages(['file' => __('imports.file_empty')]);
        }

        return ['headers' => $headers, 'rows' => $rows];
    }

    /** @param  list<Sheet>  $sheets */
    public function xlsx(array $sheets): string
    {
        return $this->excel->raw(new Workbook($sheets), Excel::XLSX);
    }

    public function csv(Sheet $sheet): string
    {
        return $this->excel->raw($sheet, Excel::CSV);
    }
}
