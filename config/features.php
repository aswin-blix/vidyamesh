<?php

/*
| Features that are built in steps. A feature stays off until it works end to end,
| so the screen never shows a button that does nothing (CLAUDE.md, rule 2; decision 52).
| The screen receives these in /me as `features` and hides what is off.
*/

return [
    // The bell in the top bar and message choices on the account page (messaging pipeline, decision 65).
    'notifications' => (bool) env('FEATURE_NOTIFICATIONS', true),

    // Search across the school (Ctrl+K). On since students and guardians can be found (decision 99).
    'search' => (bool) env('FEATURE_SEARCH', true),

    // The approvals inbox and Settings → Approval workflows. On since the first workflow:
    // corrections to a student's name, date of birth and category (decision 98).
    'approvals' => (bool) env('FEATURE_APPROVALS', true),

    // Settings → Custom fields. On since students registered the first entity (decision 90).
    'custom_fields' => (bool) env('FEATURE_CUSTOM_FIELDS', true),

    // Settings → Document templates. Arrives with the first module that issues documents
    // (fee receipts, Phase 3); until then there is no document to lay out. The engine and the
    // public verification page work without it.
    'documents' => (bool) env('FEATURE_DOCUMENTS', false),

    // Settings → Modules, where a school switches its modules, and parts of modules, on and off
    // (decision 80). On since the first part a school switches: the full Aadhaar number (decision 96).
    'modules' => (bool) env('FEATURE_MODULES', true),

    // The academic year switcher. Arrives with academic years.
    'academic_year' => (bool) env('FEATURE_ACADEMIC_YEAR', false),

    // The component gallery at /dev/components, for developers only.
    'gallery' => env('APP_ENV') === 'local',
];
