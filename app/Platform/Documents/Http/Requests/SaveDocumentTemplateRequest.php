<?php

namespace App\Platform\Documents\Http\Requests;

use App\Platform\Documents\Paper;
use App\Platform\Documents\Rendering\TemplateRenderer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A template to preview or publish: its layout in HTML, its styles, and the page. */
class SaveDocumentTemplateRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => [$this->routeIs('*.publish') ? 'required' : 'nullable', 'string', 'max:120'],
            'html' => ['required', 'string', 'max:'.TemplateRenderer::MAX_BYTES],
            'css' => ['nullable', 'string', 'max:'.TemplateRenderer::MAX_BYTES],
            'paper' => ['required', 'array'],
            'paper.size' => ['required', Rule::in(Paper::SIZES)],
            'paper.orientation' => ['required', Rule::in(['portrait', 'landscape'])],
            'paper.margin_mm' => ['required', 'integer', 'between:0,40'],
        ];
    }

    public function paper(): Paper
    {
        /** @var array<string, mixed> $paper */
        $paper = (array) $this->validated('paper');

        return Paper::fromArray($paper);
    }
}
