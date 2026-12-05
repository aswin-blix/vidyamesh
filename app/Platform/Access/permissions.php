<?php

/*
| The permissions of this area. Labels are in lang/{locale}/permissions.php.
|
| levels: where a role may include the permission (platform, organization, school).
| sensitive: never implied; granted one by one (docs/architecture/08, section 3).
| impersonation: false for a permission Vidyamesh support must not use while signed in as
|   someone (decision 76): collecting or refunding money, exporting personal data, seeing
|   unmasked identifiers.
*/

return [
    'access.role.view' => [
        'levels' => ['platform', 'organization', 'school'],
    ],
    'access.role.manage' => [
        'levels' => ['platform', 'organization', 'school'],
        'sensitive' => true,
    ],
    // When Vidyamesh support signed in as someone here (decision 76).
    'access.impersonation.view' => [
        'levels' => ['school'],
    ],
];
