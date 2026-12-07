<?php

/*
| Guardians (decision 94). Core: every student has guardians. See docs/architecture/05, Section 5.
| It reads the Students module's models (students and their enrollments), as a core module's
| models may be.
*/

return [
    'key' => 'guardians',
    'kind' => 'core',
    'requires' => [],
    // What a class teacher or subject teacher teaches narrows what they see (decision 103).
    'works_with' => ['staff'],
];
