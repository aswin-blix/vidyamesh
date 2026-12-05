<?php

namespace App\Platform\Documents\Http\Controllers;

use App\Platform\Documents\Documents;
use App\Platform\Documents\DocumentTypes;
use App\Platform\Tenancy\Models\School;
use App\Platform\Tenancy\Tenancy;
use Illuminate\Http\JsonResponse;

/**
 * The public check behind a document's QR code, on the school's own address. It says only
 * whether the document is genuine and what is already printed on it; nothing else.
 */
class VerificationController
{
    public function __invoke(string $code, Documents $documents, Tenancy $tenancy): JsonResponse
    {
        $context = $tenancy->current();
        abort_unless($context !== null && $context->isSchool(), 404, __('documents.not_found'));

        $document = $documents->find($code);
        abort_if($document === null, 404, __('documents.not_found'));

        return response()->json(['data' => [
            'status' => $document->isCancelled() ? 'cancelled' : 'genuine',
            'school' => School::query()->whereKey($context->schoolId)->value('name'),
            'type_name' => DocumentTypes::has($document->type_key) ? __(DocumentTypes::get($document->type_key)->label) : null,
            'number' => $document->document_no,
            'holder_name' => $document->holder_name,
            'issued_on' => $document->issued_at->setTimezone('Asia/Kolkata')->toDateString(),
            'cancelled_on' => $document->cancelled_at?->setTimezone('Asia/Kolkata')->toDateString(),
        ]]);
    }
}
