<?php

namespace App\Platform\Files\Scanning;

/** Checks a file's bytes for malware (decision 59). */
interface VirusScanner
{
    /**
     * @param  resource  $stream  read from its current position to the end
     *
     * @throws ScannerUnavailable when the scan could not be done; the file stays pending
     */
    public function scan($stream): ScanResult;
}
