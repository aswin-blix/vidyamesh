<?php

/*
| The document template engine (docs/architecture/11, section 3; decision 71).
*/

return [
    // Gotenberg, the PDF service in compose.yaml.
    'gotenberg_url' => env('GOTENBERG_URL', 'http://localhost:53000'),

    'timeout_seconds' => (int) env('GOTENBERG_TIMEOUT', 30),
];
