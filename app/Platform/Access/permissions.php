<?php

/*
| The permissions of this area. Labels are in lang/{locale}/permissions.php.
|
| levels: where a role may include the permission (platform, organization, school).
| sensitive: never implied; granted one by one (docs/architecture/08, section 3).
*/

return [
    'access.role.view' => [
        'levels' => ['platform', 'organization', 'school'],
    ],
    'access.role.manage' => [
        'levels' => ['platform', 'organization', 'school'],
        'sensitive' => true,
    ],
];
