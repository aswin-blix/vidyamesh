<?php

namespace App\Platform\Documents;

use App\Platform\Audit\AuditLogger;
use App\Platform\Documents\Models\DocumentTemplate;
use App\Platform\Documents\Models\GeneratedDocument;
use App\Platform\Documents\Rendering\Gotenberg;
use App\Platform\Documents\Rendering\TemplateRenderer;
use App\Platform\Files\FileCategories;
use App\Platform\Files\FileStorage;
use App\Platform\Tenancy\Enums\Board;
use App\Platform\Tenancy\Models\Domain;
use App\Platform\Tenancy\Models\School;
use App\Platform\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use Twig\Error\Error as TwigError;

/**
 * Issues documents from a school's templates (decision 71).
 *
 * A module gives the data its document type declares; this fills the school's active template
 * (or the default one shipped with the module) in the Twig sandbox, adds the school's details
 * and a verification code, has Gotenberg draw the PDF, and keeps the PDF for legal records.
 */
class Documents
{
    public const FILE_CATEGORY = 'documents.issued';

    /** Crockford's base32: no I, L, O or U, so a code read aloud or typed from paper is not misread. */
    private const CODE_ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    public function __construct(
        private readonly Tenancy $tenancy,
        private readonly TemplateRenderer $renderer,
        private readonly Gotenberg $gotenberg,
        private readonly FileStorage $files,
        private readonly AuditLogger $audit,
    ) {}

    /** The school's active template for a type and language; null means the default is used. */
    public function activeTemplate(string $typeKey, string $language): ?DocumentTemplate
    {
        return DocumentTemplate::query()->where('type_key', $typeKey)->where('language', $language)->where('is_active', true)->first();
    }

    /**
     * Issue a document. Runs in the school's context, with the person issuing it as its user.
     *
     * @param  array<string, mixed>  $data  the values the type's data contract lists, nested by path
     */
    public function generate(string $typeKey, Model $subject, array $data, string $documentNo, string $holderName, string $language = 'en'): GeneratedDocument
    {
        $type = DocumentTypes::get($typeKey);
        if ($type->printout) {
            throw new LogicException("Document type [{$type->key}] is a printout: print it, it is not issued.");
        }
        $userId = $this->tenancy->require()->userId ?? throw new LogicException('A document is issued by someone: run this with a user in the context.');
        [$template, $html, $css, $paper] = $this->templateFor($type, $language);
        $school = $this->school();

        return DB::transaction(function () use ($type, $subject, $data, $documentNo, $holderName, $language, $userId, $template, $html, $css, $paper, $school) {
            $now = CarbonImmutable::now('UTC');
            $code = $this->newCode();
            $variables = [
                ...$data,
                'school' => $this->schoolVariables($school),
                'document' => $this->documentVariables($school, $documentNo, $now, $code),
            ];

            $document = GeneratedDocument::query()->create([
                'type_key' => $type->key,
                'document_template_id' => $template?->id,
                'template_version' => $template === null ? 0 : $template->version,
                'language' => $language,
                'subject_type' => $subject->getMorphClass(),
                'subject_id' => $subject->getKey(),
                'document_no' => $documentNo,
                'holder_name' => $holderName,
                'verification_code' => $code,
                'data_snapshot' => $variables,
                'status' => GeneratedDocument::ISSUED,
                'issued_by' => $userId,
                'issued_at' => $now,
            ]);

            if ($type->keepFile) {
                $pdf = $this->gotenberg->pdf($this->renderer->render($html, $variables), $css, $paper, $language);
                $file = $this->files->storeGenerated(FileCategories::get(self::FILE_CATEGORY), "{$type->key}-{$documentNo}.pdf", $pdf, 'application/pdf', $userId);
                $this->files->attach($file, $document);
                $document->forceFill(['file_id' => $file->id])->save();
            }

            return $document;
        });
    }

    /**
     * Refuse a printout longer than the most rows one may have, before its data is gathered.
     *
     * @throws ValidationException
     */
    public function assertPrintable(int $rows): void
    {
        $max = (int) config('documents.printout_max_rows');
        if ($rows > $max) {
            throw ValidationException::withMessages(['to' => __('documents.printout_too_long', ['rows' => number_format($rows), 'max' => number_format($max)])]);
        }
    }

    /**
     * Print a printout (a register, decision 109) from the school's template: drawn now, with
     * today's date, and nothing kept. Each printing is audited, with what it covered.
     *
     * @param  array<string, mixed>  $data  the values the type's data contract lists, nested by path
     * @param  array<string, mixed>  $filter  what was printed (dates, numbers), for the audit log
     */
    public function print(string $typeKey, array $data, string $language, int $rows, array $filter = []): string
    {
        $type = DocumentTypes::get($typeKey);
        if (! $type->printout) {
            throw new LogicException("Document type [{$type->key}] is issued, not printed.");
        }
        $this->assertPrintable($rows);
        [, $html, $css, $paper] = $this->templateFor($type, $language);
        $variables = [...$data, 'school' => $this->schoolVariables($this->school()), 'document' => $this->printoutVariables(CarbonImmutable::now('UTC'))];
        $pdf = $this->gotenberg->pdf($this->renderer->render($html, $variables), $css, $paper, $language);

        $this->audit->record('document.printed', null, null, [
            'type' => $type->key, 'language' => $language, 'rows' => $rows, 'filter' => $filter === [] ? null : json_encode($filter),
        ], label: __($type->label));

        return $pdf;
    }

    /** The document's PDF: the one kept when it was issued, or drawn again from the same template and data. */
    public function pdf(GeneratedDocument $document): string
    {
        if ($document->file_id !== null && $document->file !== null) {
            return $this->files->contents($document->file);
        }

        $type = DocumentTypes::get($document->type_key);

        if ($document->template !== null) {
            [$html, $css, $paper] = [$document->template->html, $document->template->css, $document->template->paperSettings()];
        } else {
            [, $html, $css, $paper] = $this->templateFor($type, $document->language, defaultOnly: true);
        }

        return $this->gotenberg->pdf($this->renderer->render($html, $document->data_snapshot), $css, $paper, $document->language);
    }

    /** Cancel an issued document. It stays on record, and checking its code says it was cancelled. */
    public function cancel(GeneratedDocument $document, string $reason): GeneratedDocument
    {
        if ($document->isCancelled()) {
            throw ValidationException::withMessages(['reason' => __('documents.already_cancelled')]);
        }

        $document->forceFill([
            'status' => GeneratedDocument::CANCELLED,
            'cancel_reason' => $reason,
            'cancelled_by' => $this->tenancy->require()->userId,
            'cancelled_at' => CarbonImmutable::now('UTC'),
        ])->save();

        return $document;
    }

    /** The document with this code, in the school of the current address. */
    public function find(string $code): ?GeneratedDocument
    {
        $code = strtoupper(trim($code));

        if (strlen($code) !== 16 || strspn($code, self::CODE_ALPHABET) !== 16) {
            return null;
        }

        return GeneratedDocument::query()->where('verification_code', $code)->first();
    }

    /**
     * Publish a new version of the school's template. It is checked first by drawing it with
     * the type's sample data, so a mistake shows in the editor and never on an issued document.
     */
    public function publish(DocumentType $type, string $language, string $name, string $html, ?string $css, Paper $paper): DocumentTemplate
    {
        $this->check($type, $html);
        $userId = $this->tenancy->require()->userId;

        return DB::transaction(function () use ($type, $language, $name, $html, $css, $paper, $userId) {
            $versions = DocumentTemplate::query()->where('type_key', $type->key)->where('language', $language)->lockForUpdate()->get();
            $versions->where('is_active', true)->each(fn (DocumentTemplate $old) => $old->forceFill(['is_active' => false])->save());

            return DocumentTemplate::query()->create([
                'type_key' => $type->key,
                'language' => $language,
                'name' => $name,
                'html' => $html,
                'css' => $css,
                'paper' => $paper->toArray(),
                'version' => (int) $versions->max('version') + 1,
                'is_active' => true,
                'created_by' => $userId,
            ]);
        });
    }

    /** Go back to the default template. The school's versions stay on record. */
    public function resetToDefault(DocumentType $type, string $language): void
    {
        $this->activeTemplate($type->key, $language)?->forceFill(['is_active' => false])->save();
    }

    /** A PDF of a template not yet published, filled with the type's sample data. */
    public function preview(DocumentType $type, string $language, string $html, ?string $css, Paper $paper): string
    {
        $this->check($type, $html);

        return $this->gotenberg->pdf($this->renderer->render($html, $this->sampleVariables($type)), $css, $paper, $language);
    }

    /**
     * Everything a template can use for this type, with sample values.
     *
     * @return array<string, mixed>
     */
    public function sampleVariables(DocumentType $type): array
    {
        $school = $this->school();

        return [
            ...$type->sampleData(),
            'school' => $this->schoolVariables($school),
            'document' => $type->printout
                ? $this->printoutVariables(CarbonImmutable::now('UTC'))
                : $this->documentVariables($school, 'SAMPLE/0001', CarbonImmutable::now('UTC'), str_repeat('0', 16)),
        ];
    }

    /** The address where anyone can check a document of this school. */
    public function verificationUrl(School $school, string $code): string
    {
        $host = Domain::query()->where('school_id', $school->id)->where('is_primary', true)->whereNotNull('verified_at')->value('host')
            ?? "{$school->slug}.".config('tenancy.base_domain');
        $app = parse_url((string) config('app.url'));
        $scheme = $app['scheme'] ?? 'https';
        $port = isset($app['port']) ? ":{$app['port']}" : '';

        return "{$scheme}://{$host}{$port}/verify/{$code}";
    }

    private function check(DocumentType $type, string $html): void
    {
        if (strlen($html) > TemplateRenderer::MAX_BYTES) {
            throw ValidationException::withMessages(['html' => __('documents.template_too_large')]);
        }

        try {
            $this->renderer->render($html, $this->sampleVariables($type));
        } catch (TwigError $error) {
            $line = $error->getTemplateLine();
            throw ValidationException::withMessages(['html' => __('documents.template_error', [
                'line' => $line > 0 ? $line : '—',
                'message' => $error->getRawMessage(),
            ])]);
        }
    }

    /** @return array{0: ?DocumentTemplate, 1: string, 2: ?string, 3: Paper} */
    private function templateFor(DocumentType $type, string $language, bool $defaultOnly = false): array
    {
        if (! in_array($language, DocumentTypes::LANGUAGES, true)) {
            throw new LogicException("Documents are not issued in [{$language}].");
        }

        $template = $defaultOnly ? null : $this->activeTemplate($type->key, $language);

        if ($template !== null) {
            return [$template, $template->html, $template->css, $template->paperSettings()];
        }

        $default = DocumentTypes::defaultTemplate($type, $language)
            ?? throw new LogicException("Document type [{$type->key}] has no template in [{$language}].");

        return [null, $default['html'], $default['css'], $type->paper];
    }

    private function school(): School
    {
        $context = $this->tenancy->require();

        if (! $context->isSchool()) {
            throw new LogicException('Documents are issued by a school.');
        }

        return School::query()->findOrFail($context->schoolId);
    }

    /** @return array<string, ?string> */
    private function schoolVariables(School $school): array
    {
        return [
            'name' => $school->name,
            'name_local' => $school->name_local,
            'address' => $school->address,
            'pin_code' => $school->pin_code,
            'phone' => $school->phone,
            'email' => $school->email,
            'affiliation_no' => $school->affiliation_no,
            'udise_code' => $school->udise_code,
            'board' => $this->boardName($school->board),
            'city' => $school->city,
            'state' => $school->state?->name,
            // File IDs, for the `image` filter: {{ school.logo|image }} (decision 78).
            'logo' => $this->picture($school, 'logo'),
            'letterhead' => $this->picture($school, 'letterhead'),
            'signature' => $this->picture($school, 'signature'),
            'stamp' => $this->picture($school, 'stamp'),
        ];
    }

    /** The board as printed on documents; none for a board outside the list. */
    private function boardName(?Board $board): ?string
    {
        $name = $board === null || $board === Board::Other ? null : __('documents.boards.'.$board->value);

        return is_string($name) ? $name : null;
    }

    /** The file ID of one of the school's branding pictures, if it has one. */
    private function picture(School $school, string $key): ?string
    {
        $id = $school->branding[$key] ?? null;

        return is_string($id) ? $id : null;
    }

    /** @return array<string, string> */
    private function documentVariables(School $school, string $documentNo, CarbonImmutable $issuedAt, string $code): array
    {
        return [
            'number' => $documentNo,
            'date' => $issuedAt->setTimezone('Asia/Kolkata')->toDateString(),
            'verification_code' => $code,
            'verification_url' => $this->verificationUrl($school, $code),
        ];
    }

    /** @return array<string, string> a printout has only the day it was printed */
    private function printoutVariables(CarbonImmutable $printedAt): array
    {
        return ['date' => $printedAt->setTimezone('Asia/Kolkata')->toDateString()];
    }

    private function newCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 16; $i++) {
                $code .= self::CODE_ALPHABET[random_int(0, 31)];
            }
        } while (GeneratedDocument::query()->where('verification_code', $code)->exists());

        return $code;
    }
}
