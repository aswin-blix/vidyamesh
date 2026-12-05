<?php

/*
| Plan features the Super Admin console checks (decision 73). Labels in lang/en/plans.php.
| A limit's default is used for plans that existed before the feature; null means no limit.
*/

return [
    // How many schools the organization may run. Closed schools do not count.
    'schools' => ['kind' => 'limit', 'default' => 1],
    // A school may use its own domain (erp.myschool.in) besides its Vidyamesh address.
    'custom_domains' => ['kind' => 'flag', 'default' => false],
];
