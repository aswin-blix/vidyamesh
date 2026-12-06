<?php

namespace Tests\Support;

use App\Platform\Imports\Contracts\Importer;
use App\Platform\Imports\Enums\ColumnType;
use App\Platform\Imports\ImportColumn;
use App\Platform\Imports\ImportContext;
use App\Platform\Imports\RowCheck;
use App\Platform\Imports\Values;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/**
 * A test importer of probe notes, standing in for the student importer until it exists.
 * It uses every kind of column the engine reads.
 */
class NoteImporter implements Importer
{
    public const HOUSES = ['bharathi' => 1, 'tagore' => 2];

    public function columns(): array
    {
        return [
            new ImportColumn('name', 'Name', required: true, example: 'Kavya Murugan', aliases: ['Student name'], maxLength: 100),
            new ImportColumn('mobile', 'Mobile', ColumnType::Mobile, required: true, example: '9840012345', aliases: ['Mobile No', 'Phone']),
            new ImportColumn('joined_on', 'Joined on', ColumnType::Date, example: '05/06/2026', aliases: ['Date of joining', 'DOJ']),
            new ImportColumn('fee', 'Opening balance', ColumnType::Decimal, example: '12500.00', aliases: ['Fee'], total: true),
            new ImportColumn('class', 'Class', ColumnType::Choice, required: true, example: 'VI', options: ['6' => ['Six'], '7' => ['Seven']]),
            new ImportColumn('house', 'House', ColumnType::Lookup, example: 'Bharathi'),
            new ImportColumn('siblings', 'Siblings', ColumnType::Integer, rules: ['max:5']),
            new ImportColumn('hosteller', 'Hosteller', ColumnType::YesNo),
            new ImportColumn('email', 'Email', ColumnType::Email),
        ];
    }

    public function customFieldEntity(): ?string
    {
        return 'probe_note';
    }

    public function lookup(string $column, string $text): int|string|null
    {
        return self::HOUSES[Values::comparable($text)] ?? null;
    }

    public function check(array $values, int $rowNo, ImportContext $context): RowCheck
    {
        $check = new RowCheck;
        if ($values['mobile'] === '9999999999') {
            $check->error('mobile', 'This number is blocked.');
        }
        if (($earlier = $context->seen('mobile', (string) $values['mobile'], $rowNo)) !== null) {
            $check->warn("Same mobile number as row {$earlier}.");
        }

        return $check;
    }

    public function persist(array $values, ImportContext $context): Model
    {
        if ($values['name'] === 'Explode') {
            throw new RuntimeException('The note store is down.');
        }

        return CustomNote::query()->create(['body' => $values['name'], 'custom_fields' => $values['custom_fields']]);
    }

    public function inUse(Model $record): bool
    {
        return str_contains((string) $record->getAttribute('body'), '[used]');
    }

    public function undo(Model $record): void
    {
        $record->delete();
    }
}
