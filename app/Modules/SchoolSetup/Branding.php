<?php

namespace App\Modules\SchoolSetup;

use App\Platform\Files\FileStorage;
use App\Platform\Files\Models\StoredFile;
use App\Platform\Tenancy\Models\School;

/** The pictures and colour a school prints and shows (decision 78). */
final class Branding
{
    public const PICTURES = ['logo', 'letterhead', 'signature', 'stamp'];

    /** The menu, buttons and documents keep at least this contrast against white (WCAG AA). */
    public const MIN_CONTRAST = 4.5;

    public function __construct(private readonly FileStorage $files) {}

    /**
     * The branding with each picture's ID, name and a short-lived address to show it.
     *
     * @return array<string, mixed>
     */
    public function present(School $school, bool $withUrls = true): array
    {
        $branding = $school->branding;
        $result = ['accent' => $branding['accent'] ?? null];

        foreach (self::PICTURES as $key) {
            $id = $branding[$key] ?? null;
            $file = is_string($id) ? StoredFile::query()->where('ulid', $id)->first() : null;
            $result[$key] = $file === null ? null : [
                'id' => $file->ulid,
                'name' => $file->original_name,
                'url' => $withUrls && $file->isScannedClean() ? $this->files->downloadUrl($file)['url'] : null,
            ];
        }

        return $result;
    }

    /** Contrast ratio of a #rrggbb colour against white. */
    public static function contrastOnWhite(string $hex): float
    {
        $channels = array_map(function (string $pair): float {
            $c = hexdec($pair) / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, str_split(ltrim($hex, '#'), 2));

        $luminance = 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];

        return 1.05 / ($luminance + 0.05);
    }
}
