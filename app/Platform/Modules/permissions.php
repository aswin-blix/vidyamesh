<?php

/*
| Module switches (decision 80). Labels are in lang/{locale}/permissions.php.
| Principal and School Admin choose which modules their school uses.
*/

return [
    'school.module.view' => ['levels' => ['school']],
    'school.module.manage' => ['levels' => ['school']],
];
