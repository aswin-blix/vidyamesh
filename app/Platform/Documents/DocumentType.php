<?php

namespace App\Platform\Documents;

/**
 * A kind of document a module issues, declared in its provider with DocumentTypes::define().
 *
 * The data contract lists every merge field with a sample value; the editor shows them and
 * previews with the samples. Default templates are `{language}.html` (and an optional
 * `style.css`) in $templateDirectory, usually `resources/documents/{key}`.
 *
 * A printout (a register, decision 109) is drawn from the school's template when asked for,
 * with today's date: it has no number or verification code, and nothing of it is kept.
 */
final readonly class DocumentType
{
    /**
     * @param  list<DataField>  $fields
     * @param  bool  $keepFile  legal records (receipts, TCs, report cards) are stored as PDFs; others are drawn again when opened
     * @param  bool  $cancelledByModule  cancelled only through its module (a TC's cancellation is approved first), never from the document itself
     * @param  bool  $printout  printed with Documents::print(), never issued: no number, code or kept file (decision 109)
     */
    public function __construct(
        public string $key,
        public string $label,
        public array $fields,
        public string $templateDirectory,
        public string $viewPermission,
        public string $issuePermission,
        public bool $keepFile = true,
        public Paper $paper = new Paper,
        public bool $cancelledByModule = false,
        public bool $printout = false,
    ) {}

    /** @return array<string, mixed> the samples as the template sees them, nested by path */
    public function sampleData(): array
    {
        $data = [];

        foreach ($this->fields as $field) {
            data_set($data, $field->path, $field->sample);
        }

        return $data;
    }
}
