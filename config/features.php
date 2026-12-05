<?php

/*
| Features that are built in steps. A feature stays off until it works end to end,
| so the screen never shows a button that does nothing (CLAUDE.md, rule 2; decision 52).
| The screen receives these in /me as `features` and hides what is off.
*/

return [
    // The bell in the top bar. Arrives with the messaging pipeline (Phase 1b).
    'notifications' => (bool) env('FEATURE_NOTIFICATIONS', false),

    // Search across the school (Ctrl+K). Arrives when there is something to search.
    'search' => (bool) env('FEATURE_SEARCH', false),

    // The approvals inbox. Arrives with the first module that needs approval.
    'approvals' => (bool) env('FEATURE_APPROVALS', false),

    // Settings → Custom fields. Arrives with the first module that registers an entity
    // for custom fields (students, Phase 2); until then there is nothing to add fields to.
    'custom_fields' => (bool) env('FEATURE_CUSTOM_FIELDS', false),

    // The academic year switcher. Arrives with academic years.
    'academic_year' => (bool) env('FEATURE_ACADEMIC_YEAR', false),

    // The component gallery at /dev/components, for developers only.
    'gallery' => env('APP_ENV') === 'local',
];
