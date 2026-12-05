<?php

namespace App\Platform\Sequences;

/**
 * How a number is written: prefix, the number padded with zeros, suffix.
 * The prefix and suffix may contain {period} (the period the caller names, such as
 * "27-28") and {year} (the calendar year in IST).
 */
final readonly class SequenceFormat
{
    public const TOKENS = ['{period}', '{year}'];

    public function __construct(
        public string $prefix,
        public int $padding,
        public string $suffix = '',
    ) {}

    public function render(int $value, ?string $period, string $year): string
    {
        $tokens = ['{period}' => $period ?? '', '{year}' => $year];

        return strtr($this->prefix, $tokens)
            .str_pad((string) $value, $this->padding, '0', STR_PAD_LEFT)
            .strtr($this->suffix, $tokens);
    }
}
