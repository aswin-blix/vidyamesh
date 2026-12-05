<?php

/*
| Plan features the file store checks (decision 73). Labels in lang/en/plans.php.
*/

return [
    // Gigabytes of uploaded files across the organization. Checked when an upload starts.
    'storage_gb' => ['kind' => 'limit', 'default' => 10],
];
