<?php

// One label per permission in the registry. A test fails if one is missing.
return [
    'modules' => [
        'access' => 'Roles and users',
        'audit' => 'Audit log',
        'sequences' => 'Number series',
    ],
    'access.role.view' => 'See roles and who holds them',
    'access.role.manage' => 'Create and change roles, and give them to people',
    'audit.log.view' => 'Search the audit log: who changed what, and when',
    'sequences.series.view' => 'See how admission, receipt and other numbers are written',
    'sequences.series.edit' => 'Change the format of number series and move them forward',
];
