<?php

/*
| Fees (decision 111): fee heads, structures, each student's fees, concessions and late fees, then
| the student ledger, collection and receipts (Phase 4a). Optional. Its postings reach the books
| through the core module Books (decision 110): its posting contract (decision 115) and its models,
| which a core module's are to every module without naming it (decision 116).
*/

return [
    'key' => 'fees',
    'kind' => 'optional',
    'requires' => [],
    // Each student's fees follow their year through Students' `EnrollmentChanged` (decision 113).
    'works_with' => ['students'],
];
