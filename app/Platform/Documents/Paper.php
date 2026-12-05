<?php

namespace App\Platform\Documents;

use InvalidArgumentException;

/** The page a document prints on. */
final readonly class Paper
{
    public const SIZES = ['A4', 'A5', 'Letter', 'Legal'];

    public function __construct(
        public string $size = 'A4',
        public string $orientation = 'portrait',
        public int $marginMm = 15,
    ) {
        if (! in_array($size, self::SIZES, true) || ! in_array($orientation, ['portrait', 'landscape'], true) || $marginMm < 0 || $marginMm > 40) {
            throw new InvalidArgumentException('Unsupported paper settings.');
        }
    }

    /** @param array<string, mixed> $value */
    public static function fromArray(array $value): self
    {
        return new self((string) ($value['size'] ?? 'A4'), (string) ($value['orientation'] ?? 'portrait'), (int) ($value['margin_mm'] ?? 15));
    }

    /** @return array{size: string, orientation: string, margin_mm: int} */
    public function toArray(): array
    {
        return ['size' => $this->size, 'orientation' => $this->orientation, 'margin_mm' => $this->marginMm];
    }

    /** The CSS that sets the page, so Chromium uses it. */
    public function css(): string
    {
        return "@page { size: {$this->size} {$this->orientation}; margin: {$this->marginMm}mm; }";
    }
}
