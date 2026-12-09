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
    // The fee counter and receipts (decision 120). Document 08, "Collect payment, issue receipt"
    // (Accountant VC; Cashier VC in their own session): taken in one's own open session, never on
    // someone's behalf. Choosing which dues a payment settles is the Accountant's (Section 3,
    // sensitive). Every receipt is seen by the Accountant, the Principal and the Auditor; a
    // Cashier sees those of their own sessions.
    'fees.payment.collect' => ['levels' => ['school'], 'impersonation' => false],
    'fees.allocation.override' => ['levels' => ['school'], 'sensitive' => true, 'impersonation' => false],
    'fees.receipt.view' => ['levels' => ['school']],
    'fees.receipt.cancel' => ['levels' => ['school'], 'impersonation' => false],
    // The cheque register (decision 122). Document 08, "Cheques, day-end closing" (Accountant VEA,
    // Cashier VC ses): every cheque is seen by those who see every receipt; a Cashier sees the
    // cheques of their own sessions with fees.payment.collect. Depositing, clearing and bouncing
    // are the Accountant's, never on someone's behalf.
    'fees.cheque.view' => ['levels' => ['school']],
    'fees.cheque.manage' => ['levels' => ['school'], 'impersonation' => false],
    // Day-end closing (decision 123), the same row of document 08: every session's closing and the
    // cash deposits are seen by those who see every receipt; a person who takes fees closes and
    // sees their own sessions with fees.payment.collect. Recording cash taken to the bank is the
    // Accountant's, never on someone's behalf; they also hear of a difference in the cash counted.
    'fees.closing.view' => ['levels' => ['school']],
    'fees.cash.deposit' => ['levels' => ['school'], 'impersonation' => false],
    // Online payments (decision 124). Document 08, "Gateway settings and reconciliation" (Accountant
    // VE): connecting a legal entity's merchant account with its keys, asked with the password
    // again; never on someone's behalf.
    'fees.gateway.manage' => ['levels' => ['school'], 'sensitive' => true, 'impersonation' => false],
];
