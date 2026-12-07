<?php

/*
| Staff (decision 100). Core: every school has staff. See docs/architecture/05, Section 5.
| It reads School setup's models (sections, subjects, batches) for allocation, as a core
| module's models may be.
*/

return [
    'key' => 'staff',
    'kind' => 'core',
    'requires' => [],
    'works_with' => [],
];
