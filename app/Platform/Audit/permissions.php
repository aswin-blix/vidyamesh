<?php

/*
| The audit log. Labels are in lang/{locale}/permissions.php.
| docs/architecture/08: Principal and School Admin in a school; Chairman and Group Admin
| for the organization; Super Admin for the platform's own log.
*/

return [
    'audit.log.view' => [
        'levels' => ['platform', 'organization', 'school'],
    ],
];
