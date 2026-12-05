<?php

/*
| The Super Admin console. Labels are in lang/{locale}/permissions.php.
| docs/architecture/08, Section 9 (decision 72). Held only at the platform scope, on the admin
| host, with two-step sign-in.
*/

return [
    'platform.organization.view' => ['levels' => ['platform']],
    'platform.organization.manage' => ['levels' => ['platform'], 'sensitive' => true],
];
