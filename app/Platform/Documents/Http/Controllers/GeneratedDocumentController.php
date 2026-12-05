<?php

namespace App\Platform\Documents\Http\Controllers;

use App\Platform\Documents\Documents;
use App\Platform\Documents\DocumentTypes;
use App\Platform\Documents\Http\Requests\CancelDocumentRequest;
use App\Platform\Documents\Models\GeneratedDocument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** An issued document: its PDF, and cancelling it. Who may do either is set by its type. */
class GeneratedDocumentController
{
    public function __construct(private readonly Documents $documents) {}

    public function show(GeneratedDocument $document): JsonResponse
    {
        return response()->json(['data' => $this->present($document)]);
    }

    public function pdf(GeneratedDocument $document): Response
    {
        $name = rawurlencode("{$document->type_key}-{$document->document_no}.pdf");

        return response($this->documents->pdf($document), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename*=UTF-8''{$name}",
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function cancel(CancelDocumentRequest $request, GeneratedDocument $document): JsonResponse
    {
        $this->documents->cancel($document, (string) $request->validated('reason'));

        return response()->json(['data' => $this->present($document)]);
    }

    /** @return array<string, mixed> */
    private function present(GeneratedDocument $document): array
    {
        return [
            'id' => $document->ulid,
            'type' => $document->type_key,
            'type_name' => DocumentTypes::has($document->type_key) ? __(DocumentTypes::get($document->type_key)->label) : $document->type_key,
            'number' => $document->document_no,
            'holder_name' => $document->holder_name,
            'language' => $document->language,
            'template_version' => $document->template_version,
            'status' => $document->status,
            'cancel_reason' => $document->cancel_reason,
            'cancelled_at' => $document->cancelled_at?->toIso8601String(),
            'issued_at' => $document->issued_at->toIso8601String(),
            'verification_code' => $document->verification_code,
        ];
    }
}
