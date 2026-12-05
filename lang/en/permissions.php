<?php

// One label per permission in the registry. A test fails if one is missing.
return [
    'modules' => [
        'access' => 'Roles and users',
    ],
    'access.role.view' => 'See roles and who holds them',
    'access.role.manage' => 'Create and change roles, and give them to people',
];
