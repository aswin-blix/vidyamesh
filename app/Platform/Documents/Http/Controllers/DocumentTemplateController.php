<?php

namespace App\Platform\Documents\Http\Controllers;

use App\Platform\Documents\DataField;
use App\Platform\Documents\Documents;
use App\Platform\Documents\DocumentType;
use App\Platform\Documents\DocumentTypes;
use App\Platform\Documents\Http\Requests\SaveDocumentTemplateRequest;
use App\Platform\Documents\Models\DocumentTemplate;
use App\Platform\Tenancy\Tenancy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use InvalidArgumentException;

/**
 * The documents modules issue, and this school's layout of each in each language. Without a
 * template of its own the school prints the default one shipped with the module.
 */
class DocumentTemplateController
{
    public function __construct(private readonly Documents $documents, private readonly Tenancy $tenancy) {}

    public function index(): JsonResponse
    {
        abort_unless($this->tenancy->require()->isSchool(), 404);

        $active = DocumentTemplate::query()->where('is_active', true)->get()->keyBy(fn (DocumentTemplate $t) => "{$t->type_key}|{$t->language}");

        $data = [];
        foreach (DocumentTypes::all() as $type) {
            $languages = [];
            foreach (DocumentTypes::LANGUAGES as $language) {
                $template = $active->get("{$type->key}|{$language}");
                $languages[] = [
                    'language' => $language,
                    'customised' => $template !== null,
                    'version' => $template?->version,
                    'has_default' => DocumentTypes::defaultTemplate($type, $language) !== null,
                ];
            }
            $data[] = ['key' => $type->key, 'name' => __($type->label), 'languages' => $languages];
        }

        return response()->json(['data' => $data]);
    }

    public function show(string $key, string $language): JsonResponse
    {
        [$type, $language] = $this->find($key, $language);
        $template = $this->documents->activeTemplate($type->key, $language);
        $default = DocumentTypes::defaultTemplate($type, $language);

        $history = DocumentTemplate::query()->where('type_key', $type->key)->where('language', $language)
            ->orderByDesc('version')->limit(20)->get()
            ->map(fn (DocumentTemplate $t) => ['version' => $t->version, 'name' => $t->name, 'active' => $t->is_active, 'created_at' => $t->created_at->toIso8601String()])
            ->all();

        return response()->json(['data' => [
            'key' => $type->key,
            'name' => __($type->label),
            'language' => $language,
            'customised' => $template !== null,
            'version' => $template?->version,
            'template_name' => $template !== null ? $template->name : __($type->label),
            'html' => $template !== null ? $template->html : ($default['html'] ?? ''),
            'css' => $template !== null ? $template->css : ($default['css'] ?? null),
            'paper' => ($template?->paperSettings() ?? $type->paper)->toArray(),
            'has_default' => $default !== null,
            'fields' => [
                ...array_map(fn (DataField $field) => ['path' => $field->path, 'label' => __($field->label), 'sample' => $field->sample], $type->fields),
                ...$this->builtInFields($type),
            ],
            'history' => $history,
        ]]);
    }

    public function preview(SaveDocumentTemplateRequest $request, string $key, string $language): Response
    {
        [$type, $language] = $this->find($key, $language);
        $css = $request->validated('css');
        $pdf = $this->documents->preview($type, $language, (string) $request->validated('html'), is_string($css) ? $css : null, $request->paper());

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="preview.pdf"',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function publish(SaveDocumentTemplateRequest $request, string $key, string $language): JsonResponse
    {
        [$type, $language] = $this->find($key, $language);
        $css = $request->validated('css');
        $template = $this->documents->publish($type, $language, (string) $request->validated('name'), (string) $request->validated('html'), is_string($css) && $css !== '' ? $css : null, $request->paper());

        return $this->show($type->key, $template->language);
    }

    public function reset(string $key, string $language): JsonResponse
    {
        [$type, $language] = $this->find($key, $language);
        abort_if(DocumentTypes::defaultTemplate($type, $language) === null, 422, __('documents.no_default'));
        $this->documents->resetToDefault($type, $language);

        return $this->show($type->key, $language);
    }

    /** @return array{0: DocumentType, 1: string} */
    private function find(string $key, string $language): array
    {
        abort_unless($this->tenancy->require()->isSchool() && in_array($language, DocumentTypes::LANGUAGES, true), 404);

        try {
            return [DocumentTypes::get($key), $language];
        } catch (InvalidArgumentException) {
            abort(404);
        }
    }

    /** @return list<array{path: string, label: string, sample: mixed}> */
    private function builtInFields(DocumentType $type): array
    {
        $sample = $this->documents->sampleVariables($type);
        $fields = [];

        foreach (['school', 'document'] as $group) {
            foreach ((array) $sample[$group] as $name => $value) {
                $fields[] = ['path' => "{$group}.{$name}", 'label' => __("documents.built_in.{$group}.{$name}"), 'sample' => $value];
            }
        }

        return $fields;
    }
}
