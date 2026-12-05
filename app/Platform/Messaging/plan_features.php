<?php

/*
| Plan features the messaging pipeline checks (decision 73). Labels in lang/en/plans.php.
| Without one, the pipeline skips the channel with the reason `not_in_plan`.
*/

return [
    'whatsapp' => ['kind' => 'flag', 'default' => false],
    'voice' => ['kind' => 'flag', 'default' => false],
];
