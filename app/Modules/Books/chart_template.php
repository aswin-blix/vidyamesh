<?php

/*
| The chart of accounts each legal entity starts with (document 10, Section 4; decision 110).
| Codes are suggestions: the entity renames, renumbers and adds accounts. Each line:
| code => [name, kind, parent code or null, is_group, system key or null, is_contra].
| A system key is the name a posting rule asks for; it is kept in account_mappings, so the
| rules still find the account when it is renamed or renumbered. Each bank account of the entity
| gets an account in the group mapped as bank_group, with the key bank:{id}; gateway accounts come
| with online collection (Phase 4a M5) in the group mapped as gateway_group.
*/

return [
    '1000' => ['Assets', 'asset', null, true, null, false],
    '1110' => ['Cash in Hand – Fee Counter', 'asset', '1000', false, 'cash', false],
    '1120' => ['Petty Cash', 'asset', '1000', false, 'petty_cash', false],
    '1210' => ['Bank Accounts', 'asset', '1000', true, 'bank_group', false],
    '1310' => ['Cheques in Hand', 'asset', '1000', false, 'cheques_in_hand', false],
    '1320' => ['Payment Gateway Clearing', 'asset', '1000', true, 'gateway_group', false],
    '1410' => ['Fees Receivable', 'asset', '1000', false, 'fees_receivable', false],
    '1420' => ['RTE Reimbursement Receivable', 'asset', '1000', false, 'rte_receivable', false],
    '1510' => ['Fixed Assets', 'asset', '1000', true, null, false],
    '2000' => ['Liabilities', 'liability', null, true, null, false],
    '2110' => ['Advance Fees from Students', 'liability', '2000', false, 'advance_from_students', false],
    '2120' => ['Fees Received in Advance', 'liability', '2000', false, 'unearned_fees', false],
    '2130' => ['Caution and Security Deposits', 'liability', '2000', false, 'caution_deposits', false],
    '2140' => ['Refunds Payable', 'liability', '2000', false, 'refunds_payable', false],
    '2210' => ['Statutory Dues (PF, ESI, PT, TDS)', 'liability', '2000', false, null, false],
    '2310' => ['Sundry Creditors', 'liability', '2000', false, null, false],
    '3000' => ['Funds', 'fund', null, true, null, false],
    '3110' => ['General Fund', 'fund', '3000', false, 'general_fund', false],
    '3120' => ['Corpus Fund', 'fund', '3000', false, null, false],
    '4000' => ['Income', 'income', null, true, null, false],
    '4110' => ['Tuition Fees', 'income', '4000', false, null, false],
    '4120' => ['Admission Fees', 'income', '4000', false, null, false],
    '4130' => ['Transport Fees', 'income', '4000', false, null, false],
    '4190' => ['Other Fees', 'income', '4000', false, null, false],
    '4210' => ['Late Fees and Fines', 'income', '4000', false, 'late_fees', false],
    '4310' => ['Cheque Bounce Charges', 'income', '4000', false, 'bounce_charges', false],
    '4910' => ['Fee Concessions and Scholarships', 'income', '4000', false, 'fee_concessions', true],
    '5000' => ['Expenses', 'expense', null, true, null, false],
    '5110' => ['Salaries and Wages', 'expense', '5000', false, null, false],
    '5510' => ['Payment Gateway Charges', 'expense', '5000', false, 'gateway_charges', false],
    '5520' => ['Bank Charges', 'expense', '5000', false, null, false],
    '5910' => ['Bad Debts Written Off', 'expense', '5000', false, 'bad_debts', false],
];
