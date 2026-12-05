<?php

namespace App\Platform\Sequences;

use App\Platform\Sequences\Enums\ResetRule;

/** A number series a module uses, with the format a school starts with. */
final readonly class SeriesDefinition
{
    /** @param  string  $label  translation key of the series' name */
    public function __construct(
        public string $key,
        public string $label,
        public SequenceFormat $format,
        public ResetRule $resetRule = ResetRule::Never,
    ) {}
}
