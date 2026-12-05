<?php

/*
| Features that are built in steps. A feature stays off until it works end to end,
| so the screen never shows a button that does nothing (CLAUDE.md, rule 2; decision 52).
| The screen receives these in /me as `features` and hides what is off.
*/

return [
    // The bell in the top bar and message choices on the account page (messaging pipeline, decision 65).
    'notifications' => (bool) env('FEATURE_NOTIFICATIONS', true),

    // Search across the school (Ctrl+K). Arrives when there is something to search.
    'search' => (bool) env('FEATURE_SEARCH', false),

    // The approvals inbox. Arrives with the first module that needs approval.
    'approvals' => (bool) env('FEATURE_APPROVALS', false),

    // Settings → Custom fields. Arrives with the first module that registers an entity
    // for custom fields (students, Phase 2); until then there is nothing to add fields to.
    'custom_fields' => (bool) env('FEATURE_CUSTOM_FIELDS', false),

    // Settings → Document templates. Arrives with the first module that issues documents
    // (fee receipts, Phase 3); until then there is no document to lay out. The engine and the
    // public verification page work without it.
    'documents' => (bool) env('FEATURE_DOCUMENTS', false),

    // Settings → Modules, where a school switches its modules on and off (decision 80). Arrives
    // with the first optional module; until then there is nothing to switch, and the list would be empty.
    'modules' => (bool) env('FEATURE_MODULES', false),

    // The academic year switcher. Arrives with academic years.
    'academic_year' => (bool) env('FEATURE_ACADEMIC_YEAR', false),

    // The component gallery at /dev/components, for developers only.
    'gallery' => env('APP_ENV') === 'local',
];
