<?php

/*
| The document template engine (docs/architecture/11, section 3; decision 71).
*/

return [
    // Gotenberg, the PDF service in compose.yaml.
    'gotenberg_url' => env('GOTENBERG_URL', 'http://localhost:53000'),

    'timeout_seconds' => (int) env('GOTENBERG_TIMEOUT', 30),

    // The most rows one printout (a register, decision 109) may have; a longer one is printed in parts.
    'printout_max_rows' => 2000,
];
