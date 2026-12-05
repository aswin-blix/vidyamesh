<?php

namespace App\Platform\Documents;

use App\Platform\Audit\AuditSubjects;
use App\Platform\Documents\Models\DocumentTemplate;
use App\Platform\Documents\Models\GeneratedDocument;
use App\Platform\Documents\Policies\GeneratedDocumentPolicy;
use App\Platform\Files\FileCategories;
use App\Platform\Files\FileCategory;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/** Modules declare their document types with DocumentTypes::define() in their own providers. */
class DocumentsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        AuditSubjects::register('document_template', DocumentTemplate::class);
        AuditSubjects::register('generated_document', GeneratedDocument::class);
        Gate::policy(GeneratedDocument::class, GeneratedDocumentPolicy::class);

        // The PDFs of issued documents. Only the server stores them.
        FileCategories::define(new FileCategory(Documents::FILE_CATEGORY, ['application/pdf' => ['pdf']], 20 * 1024 * 1024, serverOnly: true));

        // The public check of a document's code: enough for a person, too slow to guess codes.
        RateLimiter::for('verify', fn (Request $request) => Limit::perMinute(20)->by((string) $request->ip()));
        // Each preview is a Chromium render.
        RateLimiter::for('document-preview', fn (Request $request) => Limit::perMinute(30)->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));
    }
}
