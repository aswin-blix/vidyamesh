<?php

namespace App\Platform\Files\Scanning;

use RuntimeException;

/** The scanner could not be reached or gave no answer. The scan is tried again later. */
class ScannerUnavailable extends RuntimeException {}
