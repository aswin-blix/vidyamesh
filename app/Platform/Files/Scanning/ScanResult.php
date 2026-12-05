<?php

namespace App\Platform\Files\Scanning;

final readonly class ScanResult
{
    private function __construct(public bool $infected, public ?string $signature = null) {}

    public static function clean(): self
    {
        return new self(false);
    }

    public static function infected(string $signature): self
    {
        return new self(true, $signature);
    }
}
