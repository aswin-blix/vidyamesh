<?php

namespace App\Platform\Imports\Http\Controllers;

use App\Platform\Files\Models\StoredFile;
use App\Platform\Imports\Enums\RowStatus;
use App\Platform\Imports\ImportColumn;
use App\Platform\Imports\ImporterDefinition;
use App\Platform\Imports\Importers;
use App\Platform\Imports\Imports;
use App\Platform\Imports\Models\ImportBatch;
use App\Platform\Imports\Models\ImportRow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * The import engine's API (decision 84). Every route needs imports.batch.run; each importer
 * also needs its own permission, so a person sees and touches only the batches they may run.
 */
class ImportController
{
    public function __construct(private readonly Imports $imports) {}

    public function importers(Request $request): JsonResponse
    {
        $usable = array_filter(Importers::all(), fn (ImporterDefinition $d) => $request->user()?->can($d->permission) === true);

        return response()->json(['data' => array_values(array_map(fn (ImporterDefinition $d) => [
            'key' => $d->key,
            'label' => __($d->label),
            'columns' => array_map(fn (ImportColumn $c) => $this->column($c), $this->imports->columns($d)),
        ], $usable))]);
    }

    public function template(Request $request, string $importer): Response
    {
        $definition = $this->importer($request, $importer);

        return $this->file($this->imports->template($definition), Str::slug(__($definition->label)).'-template.xlsx');
    }

    public function index(Request $request): JsonResponse
    {
        $keys = array_keys(array_filter(Importers::all(), fn (ImporterDefinition $d) => $request->user()?->can($d->permission) === true));
        $batches = ImportBatch::query()->with('file')->whereIn('importer_key', $keys)
            ->when($request->query('importer'), fn ($q, $key) => $q->where('importer_key', $key))
            ->latest('id')->limit(50)->get();

        return response()->json(['data' => $batches->map(fn (ImportBatch $b) => $this->batch($b))->all()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['importer' => ['required', 'string'], 'file_id' => ['required', 'string']]);
        $definition = $this->importer($request, $data['importer']);
        $file = StoredFile::query()->where('ulid', $data['file_id'])->first();
        abort_if($file === null, 422, __('imports.file_not_yours'));

        $batch = $this->imports->start($definition, $file, (int) $request->user()?->getAuthIdentifier());

        return response()->json(['data' => $this->batch($batch, withDetail: true)], 201);
    }

    public function show(Request $request, string $batch): JsonResponse
    {
        $row = $this->find($request, $batch);
        $status = $request->query('rows');
        $rows = ImportRow::query()->where('import_batch_id', $row->id)
            ->when(in_array($status, ['error', 'warning', 'failed'], true), fn ($q) => $q->where('status', $status),
                fn ($q) => $q->whereIn('status', [RowStatus::Error->value, RowStatus::Warning->value, RowStatus::Failed->value]))
            ->orderBy('row_no')->paginate(50);

        return response()->json([
            'data' => $this->batch($row, withDetail: true),
            'rows' => collect($rows->items())->map(fn (ImportRow $r) => [
                'row_no' => $r->row_no, 'status' => $r->status->value, 'raw' => $r->raw, 'errors' => $r->errors, 'warnings' => $r->warnings,
            ])->all(),
            'meta' => ['current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'total' => $rows->total()],
        ]);
    }

    public function map(Request $request, string $batch): JsonResponse
    {
        $data = $request->validate(['mapping' => ['present', 'array'], 'mapping.*' => ['nullable', 'string']]);
        $row = $this->imports->map($this->find($request, $batch), $data['mapping'], (int) $request->user()?->getAuthIdentifier());

        return response()->json(['data' => $this->batch($row, withDetail: true)]);
    }

    public function run(Request $request, string $batch): JsonResponse
    {
        $data = $request->validate(['totals_confirmed' => ['sometimes', 'boolean']]);
        $row = $this->imports->run($this->find($request, $batch), (bool) ($data['totals_confirmed'] ?? false));

        return response()->json(['data' => $this->batch($row->refresh(), withDetail: true)]);
    }

    public function rollBack(Request $request, string $batch): JsonResponse
    {
        $row = $this->imports->rollBack($this->find($request, $batch), (int) $request->user()?->getAuthIdentifier());

        return response()->json(['data' => $this->batch($row, withDetail: true)]);
    }

    public function errors(Request $request, string $batch): Response
    {
        $row = $this->find($request, $batch);

        return $this->file($this->imports->errorFile($row), Str::slug(pathinfo($row->file->original_name, PATHINFO_FILENAME)).'-errors.xlsx');
    }

    private function importer(Request $request, string $key): ImporterDefinition
    {
        abort_unless(Importers::has($key), 404);
        $definition = Importers::get($key);
        abort_unless($request->user()?->can($definition->permission) === true, 403);

        return $definition;
    }

    private function find(Request $request, string $ulid): ImportBatch
    {
        $batch = ImportBatch::query()->with('file')->where('ulid', $ulid)->firstOrFail();
        $this->importer($request, $batch->importer_key);

        return $batch;
    }

    /** @return array<string, mixed> */
    private function batch(ImportBatch $batch, bool $withDetail = false): array
    {
        $data = [
            'id' => $batch->ulid,
            'importer' => $batch->importer_key,
            'file_name' => $batch->file->original_name,
            'status' => $batch->status->value,
            'failure' => $batch->failure,
            'counts' => [
                'total' => $batch->total_rows, 'ok' => $batch->ok_rows, 'warning' => $batch->warning_rows, 'error' => $batch->error_rows,
                'imported' => $batch->imported_rows, 'failed' => $batch->failed_rows,
            ],
            'totals' => $batch->totals,
            'created_at' => $batch->created_at->toIso8601String(),
            'completed_at' => $batch->completed_at?->toIso8601String(),
            'rolled_back_at' => $batch->rolled_back_at?->toIso8601String(),
        ];

        if ($withDetail) {
            $data['headers'] = $batch->headers;
            $data['mapping'] = $batch->mapping === null ? null : (object) $batch->mapping;
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function column(ImportColumn $column): array
    {
        return [
            'key' => $column->key,
            'label' => Imports::label($column),
            'type' => $column->type->value,
            'required' => $column->required,
            'example' => $column->example,
            'total' => $column->total,
        ];
    }

    private function file(string $bytes, string $name): Response
    {
        return new Response($bytes, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
