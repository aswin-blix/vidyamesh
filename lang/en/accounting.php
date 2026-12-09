<?php

/*
| Accounting: the books of each legal entity (decision 110).
*/

return [
    'lock_workflow' => 'Locking a month of the books',
    'lock_title' => 'Lock :period in the books of :entity',
    'entity_inactive' => ':name is not active. Books are set up for an active legal entity.',
    'already_set_up' => 'The books of :name are already set up.',
    'not_set_up' => 'The books of :name are not set up yet.',
    'no_bank_group' => 'The chart has no group for bank accounts. Ask support to check the books.',
    'year_too_early' => 'Financial year :year has not started yet. The next year is added once it has.',
    'lock_waiting' => 'A request to lock :period is already waiting for approval.',
    'already_locked' => ':period is already locked.',
    'not_ended' => ':period has not ended yet. A month is locked after its last day.',
    'earlier_open' => 'Lock :earlier first. Months are locked in order.',
    'parent_unknown' => 'Choose a group of this chart.',
    'parent_kind' => 'An account stays under a group of the same kind: assets, liabilities, funds, income or expenses.',
    'parent_inside' => 'A group cannot go under itself or one of its own groups.',
    'code_taken' => 'Code :code is already used in this chart.',
    'account_in_use' => 'This account is used for :key. It stays active.',
    'group_has_accounts' => 'This group has active accounts. Make them inactive or move them first.',
    'basis_not_chosen' => 'Choose the accounting basis of :name before anything is posted to its books.',
    'no_mapping' => 'The books of :name have no account for :key.',
    'no_year_for' => 'The books of :name have no financial year for :date.',
    'period_locked' => ':period is locked. Nothing more is posted to it.',
    // What the posting rules use each account for.
    'keys' => [
        'cash' => 'cash at the fee counter',
        'petty_cash' => 'petty cash',
        'bank' => 'a bank account',
        'bank_group' => 'bank accounts',
        'cheques_in_hand' => 'cheques in hand',
        'gateway_group' => 'payment gateway clearing',
        'gateway_clearing' => 'a payment gateway account\'s clearing',
        'fees_receivable' => 'fees receivable',
        'rte_receivable' => 'RTE reimbursement receivable',
        'advance_from_students' => 'advance fees from students',
        'unearned_fees' => 'fees received in advance',
        'caution_deposits' => 'caution deposits',
        'refunds_payable' => 'refunds payable',
        'general_fund' => 'the general fund',
        'late_fees' => 'late fees',
        'bounce_charges' => 'cheque bounce charges',
        'fee_concessions' => 'fee concessions',
        'gateway_charges' => 'payment gateway charges',
        'bad_debts' => 'bad debts written off',
    ],
];
