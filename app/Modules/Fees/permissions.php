<?php

/*
| Fees (decision 111). Labels are in lang/{locale}/permissions.php. Document 08, rows "Fee heads,
| structures, late fee rules" (Accountant VCED; Cashier, Admission Counselor V) and "Fee structures
| and heads" (Principal, Vice Principal, School Admin V); the Auditor reads fees.
*/

return [
    'fees.setup.view' => ['levels' => ['school']],
    // Fee groups and heads; with part B, structures and installments; with part D, late fee rules.
    'fees.setup.manage' => ['levels' => ['school']],
];
