<?php

/*
| Messaging. Labels are in lang/{locale}/permissions.php.
| docs/architecture/08, "Message templates and credits": Principal VE, Vice Principal V,
| School Admin VCED. Templates are declared by modules, so a school only changes its wording
| and provider details. The message log follows the same row.
*/

return [
    'messaging.template.view' => ['levels' => ['school']],
    'messaging.template.edit' => ['levels' => ['school']],
    'messaging.log.view' => ['levels' => ['school']],
    'messaging.wallet.view' => ['levels' => ['school']],
];
