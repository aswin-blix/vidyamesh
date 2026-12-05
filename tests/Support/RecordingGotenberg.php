<?php

namespace Tests\Support;

use App\Platform\Documents\Paper;
use App\Platform\Documents\Rendering\Gotenberg;

/** The real PDF service, keeping the pages it was asked to draw so a test can read them. */
class RecordingGotenberg extends Gotenberg
{
    /** @var list<string> */
    public array $bodies = [];

    public function pdf(string $body, ?string $css, Paper $paper, string $language): string
    {
        $this->bodies[] = $body;

        return parent::pdf($body, $css, $paper, $language);
    }

    public function last(): string
    {
        return (string) end($this->bodies);
    }
}
