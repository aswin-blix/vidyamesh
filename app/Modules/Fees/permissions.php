<?php

/*
| Fees (decision 111). Labels are in lang/{locale}/permissions.php. Document 08, rows "Fee heads,
| structures, late fee rules" (Accountant VCED; Cashier, Admission Counselor V) and "Fee structures
| and heads" (Principal, Vice Principal, School Admin V); the Auditor reads fees.
*/

return [
    'fees.setup.view' => ['levels' => ['school']],
    // Fee groups and heads; structures and installments (part B); kinds of concession and late fee rules (part D).
    'fees.setup.manage' => ['levels' => ['school']],
    // Each student's fees: the structures that apply and the installments they pay (decision 113).
    // Document 08, "Student fee plan, demands" (Accountant VCE; Cashier V) and "Student ledger and
    // dues" (Principal, Vice Principal, School Admin V); the Auditor reads fees. With M3, demands.
    'fees.plan.view' => ['levels' => ['school']],
    // Which optional fee heads a student takes, and from when.
    'fees.plan.manage' => ['levels' => ['school']],
    // Concessions (decision 114). Document 08, "Concessions" (Accountant VC, Cashier V; Principal VA,
    // Vice Principal V, School Admin VC); the Principal approves above ₹5,000 in My approvals.
    'fees.concession.view' => ['levels' => ['school']],
    'fees.concession.request' => ['levels' => ['school']],
];
