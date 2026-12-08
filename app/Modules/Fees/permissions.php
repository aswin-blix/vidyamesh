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
    // Charges, late fees, waivers and write-offs (decision 117). Document 08, "Charges to a student"
    // (Accountant VC) and Section 4: a waiver (the Accountant approves above ₹500; the Cashier asks
    // from M4, with the counter) and a write-off (the Accountant asks, the Principal approves).
    // Neither is done on someone's behalf in a support session.
    'fees.charge.create' => ['levels' => ['school']],
    'fees.late_fee.assess' => ['levels' => ['school']],
    'fees.waiver.request' => ['levels' => ['school'], 'impersonation' => false],
    'fees.write_off.request' => ['levels' => ['school'], 'impersonation' => false],
    // Opening fee balances from the old registers, through the import wizard (decision 119).
    'fees.opening.import' => ['levels' => ['school'], 'impersonation' => false],
];
