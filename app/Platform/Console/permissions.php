<?php

/*
| The Super Admin console. Labels are in lang/{locale}/permissions.php.
| docs/architecture/08, Section 9 (decision 72). Held only at the platform scope, on the admin
| host, with two-step sign-in.
*/

return [
    'platform.organization.view' => ['levels' => ['platform']],
    'platform.organization.manage' => ['levels' => ['platform'], 'sensitive' => true],
    // Plans, their features and limits (decision 73).
    'platform.plan.view' => ['levels' => ['platform']],
    'platform.plan.manage' => ['levels' => ['platform']],
    // Each organization's subscription and its feature overrides (decision 73).
    'platform.subscription.view' => ['levels' => ['platform']],
    'platform.subscription.manage' => ['levels' => ['platform'], 'sensitive' => true],
    // Sign-ups from schools, and the decision on each (decision 74).
    'platform.signup.view' => ['levels' => ['platform']],
    'platform.signup.approve' => ['levels' => ['platform'], 'sensitive' => true],
    // Each school's go-live checklist (decision 75).
    'platform.implementation.view' => ['levels' => ['platform']],
    'platform.implementation.manage' => ['levels' => ['platform']],
    // Signing in as a school user for support, with a reason and a time limit (decision 76).
    'platform.impersonation.start' => ['levels' => ['platform'], 'sensitive' => true],
];
