<?php

namespace App\Platform\Imports;

use App\Platform\Audit\AuditLogger;
use App\Platform\Imports\Files\Sheet;
use App\Platform\Imports\Files\Spreadsheets;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A list written to Excel or CSV and sent straight to the browser (decision 84). Up to
 * MAX_ROWS rows; larger exports wait for queued runs. A list with personal data needs
 * data.export.personal, which is never held during a support session; every export is audited.
 */
final class Exports
{
    public const MAX_ROWS = 1000;

    public function __construct(private readonly Spreadsheets $sheets, private readonly AuditLogger $audit) {}

    /**
     * @param  string  $what  what the list is, for the file name and the audit log ("Students")
     * @param  array<string, string>  $columns  key => heading, in order
     * @param  iterable<array<string, mixed>>  $rows  each by column key
     * @param  array<string, mixed>  $filter  what the list was filtered by, for the audit log
     */
    public function download(string $what, array $columns, iterable $rows, string $format = 'xlsx', array $filter = [], bool $personal = false): Response
    {
        abort_if($personal && ! auth()->user()?->can('data.export.personal'), 403);

        $lines = [array_values($columns)];
        foreach ($rows as $row) {
            if (count($lines) > self::MAX_ROWS) {
                throw ValidationException::withMessages(['export' => __('imports.export_too_large', ['max' => self::MAX_ROWS])]);
            }
            $lines[] = array_map(fn (string $key) => self::cell($row[$key] ?? null), array_keys($columns));
        }

        $sheet = new Sheet($what, $lines);
        $bytes = $format === 'csv' ? $this->sheets->csv($sheet) : $this->sheets->xlsx([$sheet]);

        $this->audit->record('data.exported', null, null, [
            'list' => $what, 'format' => $format, 'rows' => count($lines) - 1, 'filter' => $filter === [] ? null : json_encode($filter), 'personal' => $personal ? 'yes' : 'no',
        ], label: $what);

        $name = Str::slug($what).'-'.now('Asia/Kolkata')->format('Y-m-d').'.'.$format;

        return new Response($bytes, 200, [
            'Content-Type' => $format === 'csv' ? 'text/csv; charset=UTF-8' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'no-store',
        ]);
    }

    private static function cell(mixed $value): mixed
    {
        return match (true) {
            $value === null => '',
            is_bool($value) => $value ? __('imports.template.yes') : __('imports.template.no'),
            $value instanceof \BackedEnum => (string) $value->value,
            $value instanceof \DateTimeInterface => $value->format('d/m/Y'),
            is_int($value), is_float($value), is_string($value) => $value,
            default => (string) json_encode($value),
        };
    }
}
