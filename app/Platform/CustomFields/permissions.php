<?php

/*
| Custom fields. Labels are in lang/{locale}/permissions.php.
| docs/architecture/08 has no row of its own; this follows "School profile, branding,
| settings": Principal and School Admin manage, Vice Principal views (decision 64).
| Filling fields in a record needs that entity's own edit permission, not these.
*/

return [
    'custom_fields.field.view' => [
        'levels' => ['school'],
    ],
    'custom_fields.field.manage' => [
        'levels' => ['school'],
    ],
];
