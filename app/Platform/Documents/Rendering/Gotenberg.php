<?php

namespace App\Platform\Documents\Rendering;

use App\Platform\Documents\Paper;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Turns a page of HTML into a PDF with Gotenberg's Chromium (document 02; decision 71). */
class Gotenberg
{
    public function pdf(string $body, ?string $css, Paper $paper, string $language): string
    {
        $css = str_ireplace('</style', '', (string) $css);
        $html = <<<HTML
            <!DOCTYPE html>
            <html lang="{$language}">
            <head>
            <meta charset="utf-8">
            <style>
            {$paper->css()}
            html { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            body { margin: 0; font-family: "Noto Sans", "Noto Sans Devanagari", "Noto Sans Tamil", "DejaVu Sans", sans-serif; font-size: 11pt; color: #111; }
            {$css}
            </style>
            </head>
            <body>{$body}</body>
            </html>
            HTML;

        $response = Http::timeout((int) config('documents.timeout_seconds'))
            ->attach('files', $html, 'index.html', ['Content-Type' => 'text/html'])
            ->post(rtrim((string) config('documents.gotenberg_url'), '/').'/forms/chromium/convert/html', [
                'preferCssPageSize' => 'true',
                'printBackground' => 'true',
            ]);

        if (! $response->successful() || ! str_starts_with($response->body(), '%PDF')) {
            throw new RuntimeException("Gotenberg could not make the PDF (HTTP {$response->status()}).");
        }

        return $response->body();
    }
}
