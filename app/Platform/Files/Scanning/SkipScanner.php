<?php

namespace App\Platform\Files\Scanning;

/**
 * Marks every file clean without scanning. Only for a developer's machine and the tests;
 * FilesServiceProvider refuses it anywhere else (decision 59).
 */
final class SkipScanner implements VirusScanner
{
    public function scan($stream): ScanResult
    {
        return ScanResult::clean();
    }
}
