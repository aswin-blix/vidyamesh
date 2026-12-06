<?php

namespace App\Platform\Imports;

use App\Platform\Audit\AuditLogger;
use App\Platform\CustomFields\Contracts\HasCustomFieldValues;
use App\Platform\CustomFields\CustomFields;
use App\Platform\CustomFields\Enums\FieldType;
use App\Platform\CustomFields\Models\CustomFieldDefinition;
use App\Platform\Files\FileStorage;
use App\Platform\Files\Models\StoredFile;
use App\Platform\Imports\Contracts\Importer;
use App\Platform\Imports\Enums\BatchStatus;
use App\Platform\Imports\Enums\ColumnType;
use App\Platform\Imports\Enums\RowStatus;
use App\Platform\Imports\Files\Sheet;
use App\Platform\Imports\Files\Spreadsheets;
use App\Platform\Imports\Jobs\CheckImport;
use App\Platform\Imports\Jobs\ReadImport;
use App\Platform\Imports\Jobs\RunImport;
use App\Platform\Imports\Models\ImportBatch;
use App\Platform\Imports\Models\ImportMapping;
use App\Platform\Imports\Models\ImportRow;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

/**
 * The import engine (decision 84): read a file once, map its headers, check every row without
 * writing (the dry run), then save the good rows on the queue, and undo the whole batch while
 * nothing it made is in use. Runs in the school's context.
 */
final class Imports
{
    /** The files engine category for uploaded source files. */
    public const FILES = 'imports.source';

    private const CHUNK = 200;

    public function __construct(
        private readonly Spreadsheets $sheets,
        private readonly FileStorage $files,
        private readonly CustomFields $customFields,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * The importer's columns, with the school's custom fields (except files) after them.
     *
     * @return list<ImportColumn>
     */
    public function columns(ImporterDefinition $definition): array
    {
        $importer = $definition->importer();
        $columns = $importer->columns();
        $entity = $importer->customFieldEntity();
        if ($entity === null) {
            return $columns;
        }

        foreach ($this->customFields->definitions($entity) as $field) {
            if ($field->type === FieldType::File) {
                continue;
            }
            $columns[] = $this->customFieldColumn($field);
        }

        return $columns;
    }

    public static function label(ImportColumn $column): string
    {
        // A custom field's label is the school's own text; an importer's is a translation key.
        return str_starts_with($column->key, 'custom_fields.') ? $column->label : __($column->label);
    }

    /** The template: the columns and an example row, and a sheet saying what each column takes. */
    public function template(ImporterDefinition $definition): string
    {
        $columns = $this->columns($definition);
        $help = [[__('imports.template.column'), __('imports.template.required'), __('imports.template.what'), __('imports.template.example')]];
        foreach ($columns as $column) {
            $help[] = [self::label($column), $column->required ? __('imports.template.yes') : __('imports.template.no'), $this->describe($column), (string) $column->example];
        }

        return $this->sheets->xlsx([
            new Sheet(__('imports.template.data_sheet'), [
                array_map(self::label(...), $columns),
                array_map(fn (ImportColumn $c) => (string) $c->example, $columns),
            ]),
            new Sheet(__('imports.template.help_sheet'), $help),
        ]);
    }

    /** Starts a batch from a file this person uploaded for importing; reading happens on the queue. */
    public function start(ImporterDefinition $definition, StoredFile $file, int $userId): ImportBatch
    {
        if ($file->category !== self::FILES || $file->uploaded_by !== $userId || ! $file->isUploaded()) {
            throw ValidationException::withMessages(['file_id' => __('imports.file_not_yours')]);
        }

        $batch = ImportBatch::query()->create([
            'importer_key' => $definition->key, 'file_id' => $file->id, 'status' => BatchStatus::Reading, 'started_by' => $userId,
        ]);
        ReadImport::dispatch($batch->id)->onQueue('imports');

        return $batch->refresh();
    }

    /** Reads the file into rows and proposes a mapping. */
    public function read(ImportBatch $batch): void
    {
        $definition = Importers::get($batch->importer_key);
        $file = $batch->file;
        $parsed = $this->sheets->read($this->files->contents($file), strtolower(pathinfo($file->original_name, PATHINFO_EXTENSION)));

        DB::transaction(function () use ($batch, $parsed, $definition) {
            foreach ($parsed['rows'] as $rowNo => $cells) {
                ImportRow::query()->create(['import_batch_id' => $batch->id, 'row_no' => $rowNo, 'raw' => $cells]);
            }
            $batch->update([
                'status' => BatchStatus::Mapping,
                'headers' => $parsed['headers'],
                'mapping' => $this->propose($definition, $parsed['headers']),
                'total_rows' => count($parsed['rows']),
            ]);
        });
    }

    /**
     * Saves the person's mapping (header index => column key, or null to leave a header out),
     * remembers it for the school, and starts the dry run.
     *
     * @param  array<int|string, ?string>  $mapping
     */
    public function map(ImportBatch $batch, array $mapping, int $userId): ImportBatch
    {
        $this->expect($batch, [BatchStatus::Mapping, BatchStatus::Checked]);
        $definition = Importers::get($batch->importer_key);
        $columns = collect($this->columns($definition))->keyBy('key');
        $headers = (array) $batch->headers;

        $clean = [];
        foreach ($mapping as $index => $key) {
            if ($key === null || $key === '') {
                continue;
            }
            if (! isset($headers[(int) $index]) || ! $columns->has($key)) {
                throw ValidationException::withMessages(['mapping' => __('imports.mapping_unknown')]);
            }
            if (in_array($key, $clean, true)) {
                throw ValidationException::withMessages(['mapping' => __('imports.mapping_twice', ['column' => self::label($columns[$key])])]);
            }
            $clean[(int) $index] = $key;
        }
        $missing = $columns->filter(fn (ImportColumn $c) => $c->required && ! in_array($c->key, $clean, true));
        if ($missing->isNotEmpty()) {
            throw ValidationException::withMessages(['mapping' => __('imports.mapping_required', ['columns' => $missing->map(self::label(...))->implode(', ')])]);
        }

        ImportMapping::query()->updateOrCreate(['importer_key' => $batch->importer_key], [
            'mapping' => collect($clean)->mapWithKeys(fn (string $key, int $index) => [Values::comparable($headers[$index]) => $key])->all(),
            'saved_by' => $userId,
        ]);
        $batch->update(['mapping' => $clean, 'status' => BatchStatus::Checking]);
        CheckImport::dispatch($batch->id)->onQueue('imports');

        return $batch->refresh();
    }

    /** The dry run: every row read and checked against the mapping. Nothing outside the batch is written. */
    public function check(ImportBatch $batch): void
    {
        $definition = Importers::get($batch->importer_key);
        $importer = $definition->importer();
        $columns = collect($this->columns($definition))->keyBy('key');
        $mapping = (array) $batch->mapping;
        $context = new ImportContext($batch);
        $counts = ['ok' => 0, 'warning' => 0, 'error' => 0];
        // Control totals only for amount columns this file actually fills.
        $totals = $columns->filter(fn (ImportColumn $c) => $c->total && in_array($c->key, $mapping, true))->map(fn () => BigDecimal::zero())->all();

        ImportRow::query()->where('import_batch_id', $batch->id)->orderBy('row_no')->chunkById(self::CHUNK, function ($rows) use ($importer, $columns, $mapping, $context, &$counts, &$totals) {
            foreach ($rows as $row) {
                /** @var ImportRow $row */
                [$values, $errors, $warnings] = $this->checkRow($importer, $columns->all(), $mapping, $row, $context);
                $status = $errors !== [] ? RowStatus::Error : ($warnings !== [] ? RowStatus::Warning : RowStatus::Ok);
                $counts[$status->value]++;
                if ($status->importable()) {
                    foreach (array_keys($totals) as $key) {
                        $totals[$key] = $totals[$key]->plus(BigDecimal::of($values[$key] ?? '0'));
                    }
                }
                $row->update(['values' => $values, 'errors' => $errors ?: null, 'warnings' => $warnings ?: null, 'status' => $status]);
            }
        });

        $batch->update([
            'status' => BatchStatus::Checked, 'checked_at' => CarbonImmutable::now('UTC'),
            'ok_rows' => $counts['ok'], 'warning_rows' => $counts['warning'], 'error_rows' => $counts['error'],
            'totals' => $totals === [] ? null : array_map(fn (BigDecimal $d) => (string) $d->toScale(2), $totals),
        ]);
    }

    /** Starts the live run of a checked batch. Control totals, if any, must have been confirmed. */
    public function run(ImportBatch $batch, bool $totalsConfirmed): ImportBatch
    {
        $this->expect($batch, [BatchStatus::Checked]);
        if ($batch->totals !== null && ! $totalsConfirmed) {
            throw ValidationException::withMessages(['totals_confirmed' => __('imports.confirm_totals')]);
        }
        if ($batch->ok_rows + $batch->warning_rows === 0) {
            throw ValidationException::withMessages(['batch' => __('imports.nothing_to_import')]);
        }

        $batch->update(['status' => BatchStatus::Running]);
        RunImport::dispatch($batch->id)->onQueue('imports');

        return $batch->refresh();
    }

    /** The live run: each importable row saved in its own transaction; one failure stops nothing else. */
    public function persist(ImportBatch $batch): void
    {
        $importer = Importers::get($batch->importer_key)->importer();
        $context = new ImportContext($batch);

        ImportRow::query()->where('import_batch_id', $batch->id)->whereIn('status', [RowStatus::Ok->value, RowStatus::Warning->value])
            ->orderBy('row_no')->chunkById(self::CHUNK, function ($rows) use ($importer, $context) {
                foreach ($rows as $row) {
                    /** @var ImportRow $row */
                    try {
                        $record = DB::transaction(fn () => $importer->persist((array) $row->values, $context));
                        $row->update(['status' => RowStatus::Imported, 'created_type' => $record->getMorphClass(), 'created_id' => $record->getKey()]);
                    } catch (ValidationException $invalid) {
                        $row->update(['status' => RowStatus::Failed, 'errors' => array_map(fn ($m) => (string) $m[0], $invalid->errors())]);
                    } catch (Throwable $e) {
                        report($e);
                        $row->update(['status' => RowStatus::Failed, 'errors' => ['row' => __('imports.row_failed')]]);
                    }
                }
            });

        $imported = ImportRow::query()->where('import_batch_id', $batch->id)->where('status', RowStatus::Imported->value)->count();
        $failed = ImportRow::query()->where('import_batch_id', $batch->id)->where('status', RowStatus::Failed->value)->count();
        $batch->update(['status' => BatchStatus::Completed, 'completed_at' => CarbonImmutable::now('UTC'), 'imported_rows' => $imported, 'failed_rows' => $failed]);

        $this->audit->record('import.completed', $batch, null, [
            'importer' => $batch->importer_key, 'file' => $batch->file->original_name, 'imported' => $imported, 'failed' => $failed, 'skipped' => $batch->error_rows,
        ], label: __(Importers::get($batch->importer_key)->label));
    }

    /** Takes back everything a completed batch made, unless any of it has been used since. */
    public function rollBack(ImportBatch $batch, int $userId): ImportBatch
    {
        $this->expect($batch, [BatchStatus::Completed]);
        $definition = Importers::get($batch->importer_key);
        $importer = $definition->importer();

        $made = ImportRow::query()->where('import_batch_id', $batch->id)->where('status', RowStatus::Imported->value)->orderBy('row_no')->get()
            ->map(fn (ImportRow $row) => [$row, $this->record($row)]);
        $used = $made->filter(fn (array $pair) => $pair[1] !== null && $importer->inUse($pair[1]))->map(fn (array $pair) => $pair[0]->row_no);
        if ($used->isNotEmpty()) {
            throw ValidationException::withMessages(['batch' => __('imports.in_use', ['rows' => $used->take(10)->implode(', ').($used->count() > 10 ? '…' : '')])]);
        }

        DB::transaction(function () use ($made, $importer, $batch, $userId) {
            foreach ($made as [$row, $record]) {
                if ($record !== null) {
                    $importer->undo($record);
                }
                $row->update(['status' => RowStatus::RolledBack]);
            }
            $batch->update(['status' => BatchStatus::RolledBack, 'rolled_back_at' => CarbonImmutable::now('UTC'), 'rolled_back_by' => $userId]);
        });

        $this->audit->record('import.rolled_back', $batch, ['imported' => $made->count()], ['rolled_back' => $made->count()],
            label: __($definition->label));

        return $batch->refresh();
    }

    /** The rows that could not be imported, as the file had them, with what to fix. */
    public function errorFile(ImportBatch $batch): string
    {
        $rows = [[...(array) $batch->headers, __('imports.error_file.row'), __('imports.error_file.fix')]];
        $columns = collect($this->columns(Importers::get($batch->importer_key)))->keyBy('key');

        ImportRow::query()->where('import_batch_id', $batch->id)->whereIn('status', [RowStatus::Error->value, RowStatus::Failed->value])
            ->orderBy('row_no')->each(function (ImportRow $row) use (&$rows, $batch, $columns) {
                // In the order of the columns, then anything about the whole row.
                $errors = (array) $row->errors;
                $keys = [...array_intersect($columns->keys()->all(), array_keys($errors)), ...array_diff(array_keys($errors), $columns->keys()->all())];
                $fix = implode('; ', array_map(fn (int|string $key) => ($columns->has($key) ? self::label($columns[$key]).': ' : '').$errors[$key], $keys));
                $cells = array_pad(array_values(array_map(fn ($v) => $v === null ? '' : (is_scalar($v) ? (string) $v : ''), (array) $row->raw)), count((array) $batch->headers), '');
                $rows[] = [...$cells, $row->row_no, $fix];
            });

        return $this->sheets->xlsx([new Sheet(__('imports.error_file.sheet'), $rows)]);
    }

    /**
     * @param  array<string, ImportColumn>  $columns
     * @param  array<int|string, string>  $mapping
     * @return array{0: array<string, mixed>, 1: array<string, string>, 2: list<string>}
     */
    private function checkRow(Importer $importer, array $columns, array $mapping, ImportRow $row, ImportContext $context): array
    {
        $values = [];
        $errors = [];
        foreach ($mapping as $index => $key) {
            $column = $columns[$key];
            try {
                $value = $this->readCell($column, ((array) $row->raw)[(int) $index] ?? null);
                if ($value !== null && $column->type === ColumnType::Lookup) {
                    $value = $importer->lookup($key, (string) $value) ?? throw new InvalidArgumentException(__('imports.value.not_found', ['value' => $value]));
                }
                if ($value !== null && $column->rules !== []) {
                    $validator = Validator::make(['value' => $value], ['value' => $column->rules]);
                    if ($validator->fails()) {
                        throw new InvalidArgumentException((string) $validator->errors()->first('value'));
                    }
                }
                $values[$key] = $value;
            } catch (InvalidArgumentException $invalid) {
                $errors[$key] = $invalid->getMessage();
            }
        }
        foreach ($columns as $key => $column) {
            if ($column->required && ($values[$key] ?? null) === null && ! isset($errors[$key])) {
                $errors[$key] = __('imports.value.required');
            }
        }

        // Custom fields travel together, and the custom fields engine checks them as a form would.
        $custom = [];
        foreach ($values as $key => $value) {
            if (str_starts_with($key, 'custom_fields.')) {
                unset($values[$key]);
                if ($value !== null) {
                    $custom[substr($key, 14)] = $value;
                }
            }
        }
        if ($importer->customFieldEntity() !== null) {
            $values['custom_fields'] = $custom;
            $errors += $this->checkCustomFields($importer->customFieldEntity(), $custom);
        }

        $warnings = [];
        if ($errors === []) {
            $found = $importer->check($values, $row->row_no, $context);
            $errors = $found->errors;
            $warnings = $found->warnings;
        }

        return [$values, $errors, $warnings];
    }

    private function readCell(ImportColumn $column, mixed $raw): mixed
    {
        // A multi-choice custom field: each part separated by commas is one choice.
        if ($column->type === ColumnType::Choice && $column->multiple) {
            $single = new ImportColumn($column->key, $column->label, ColumnType::Choice, options: $column->options);
            $parts = array_filter(array_map('trim', explode(',', (string) $raw)), fn ($p) => $p !== '');

            return $parts === [] ? null : array_values(array_map(fn ($p) => Values::read($single, $p), $parts));
        }

        return Values::read($column, $raw);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, string>
     */
    private function checkCustomFields(string $entity, array $values): array
    {
        $class = CustomFields::entityDefinition($entity)->model;
        /** @var Model&HasCustomFieldValues $record */
        $record = new $class;
        $record->setAttribute('custom_fields', $values);
        try {
            $this->customFields->prepare($record);
        } catch (ValidationException $invalid) {
            return array_map(fn ($m) => (string) $m[0], $invalid->errors());
        }

        return [];
    }

    private function customFieldColumn(CustomFieldDefinition $field): ImportColumn
    {
        $options = collect($field->options ?? [])->mapWithKeys(fn (array $o) => [$o['value'] => array_values(array_filter([$o['label'], $o['label_local'] ?? null]))])->all();

        return new ImportColumn(
            key: 'custom_fields.'.$field->key,
            label: $field->label,
            type: match ($field->type) {
                FieldType::Date => ColumnType::Date,
                FieldType::YesNo => ColumnType::YesNo,
                FieldType::Choice, FieldType::MultiChoice => ColumnType::Choice,
                default => ColumnType::Text,
            },
            required: $field->is_required,
            options: $options,
            aliases: array_values(array_filter([$field->key, $field->label_local])),
            multiple: $field->type === FieldType::MultiChoice,
            maxLength: $field->type === FieldType::LongText ? 2000 : 255,
        );
    }

    /**
     * header index => column key: the school's saved mapping first, then labels, keys and aliases.
     *
     * @param  list<string>  $headers
     * @return array<int, string>
     */
    private function propose(ImporterDefinition $definition, array $headers): array
    {
        $saved = (array) (ImportMapping::query()->where('importer_key', $definition->key)->value('mapping') ?? []);
        $forms = [];
        foreach ($this->columns($definition) as $column) {
            foreach ([self::label($column), __($column->label, [], 'en'), $column->key, ...$column->aliases] as $form) {
                $forms[Values::comparable((string) $form)] ??= $column->key;
            }
        }

        $mapping = [];
        foreach ($headers as $index => $header) {
            $comparable = Values::comparable($header);
            $key = $saved[$comparable] ?? $forms[$comparable] ?? null;
            if ($key !== null && ! in_array($key, $mapping, true)) {
                $mapping[$index] = $key;
            }
        }

        return $mapping;
    }

    private function describe(ImportColumn $column): string
    {
        $what = __('imports.types.'.$column->type->value);
        if ($column->options !== []) {
            $what .= ': '.implode(', ', array_map(fn ($v, $o) => $o[0] ?? $v, array_keys($column->options), $column->options));
        }

        return $what;
    }

    private function record(ImportRow $row): ?Model
    {
        $class = $row->created_type;
        if ($class === null || ! class_exists($class) || ! is_subclass_of($class, Model::class)) {
            return null;
        }

        return $class::query()->find($row->created_id);
    }

    /** @param  list<BatchStatus>  $allowed */
    private function expect(ImportBatch $batch, array $allowed): void
    {
        if (! in_array($batch->status, $allowed, true)) {
            throw ValidationException::withMessages(['batch' => __('imports.wrong_step')]);
        }
    }
}
