<?php

/*
| Students (decision 90). Core: every school has students. See docs/architecture/05, Section 5.
| It reads School setup's models (classes, sections, years), as a core module's models may be.
*/

return [
    'key' => 'students',
    'kind' => 'core',
    'requires' => [],
    // What a class teacher or subject teacher teaches narrows what they see (decision 103).
    'works_with' => ['staff', 'guardians'],
];
