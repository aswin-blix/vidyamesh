<?php

/*
| School setup (decision 78). Labels are in lang/{locale}/permissions.php.
| docs/architecture/08, Section 5, "School profile, branding, settings": Principal and
| School Admin change them, Vice Principal sees them.
*/

return [
    'school.profile.view' => ['levels' => ['school']],
    'school.profile.edit' => ['levels' => ['school']],
];
