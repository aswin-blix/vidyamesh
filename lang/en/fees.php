<?php

/*
| Fees (decision 111).
*/

return [
    'group_name_taken' => 'There is already a fee group called :name.',
    'group_has_heads' => ':name still has fee heads. Move or archive them first.',
    'group_unknown' => 'Choose a fee group from the list.',
    'group_archived' => 'Its group, :name, is archived. Bring the group back first, or choose another.',
    'entity_unknown' => 'Choose an active legal entity.',
    'books_not_set_up' => 'The books of :name are not set up yet. Set them up under Books of account first.',
    'bank_account_unknown' => 'Choose an active bank account of :name.',
    'account_must_be_income' => 'Choose an income account of the entity\'s books.',
    'account_must_be_liability' => 'A deposit is held for the student: choose a liability account, such as Caution and Security Deposits.',
    'pro_rata_recurring_only' => 'Only a fee charged by the period can be charged for part of the year.',
    'head_name_taken' => 'There is already a fee head called :value.',
    'head_code_taken' => 'Code :value is already used by another fee head.',
    'gst_rate_invalid' => 'Choose a GST rate of 0, 5, 12 or 18 per cent, or leave it empty if the fee is not taxable.',
    'head_in_structure' => ':name is in the fee structure :structure. Take it out of the structure, or archive the structure, first.',
    'head_kind_in_use' => ':name is in the fee structure :structure, so its kind cannot change.',
    'head_charging_in_use' => ':name is in the fee structure :structure. Students\' fees are worked out from whether it is optional and charged for part of the year, so these cannot change while it is in use.',

    // Fee structures (decision 112).
    'structure_workflow' => 'Fee structure',
    'approval_title' => 'Approve the fee structure :name for :year',
    'year_unknown' => 'Choose an academic year from the list.',
    'year_closed' => 'The academic year :year is closed.',
    'classes_unknown' => 'Choose at least one class from the list.',
    'streams_unknown' => 'Choose streams from the list.',
    'mediums_unknown' => 'Choose mediums from the list.',
    'structure_name_taken' => 'There is already a fee structure called :name in this year.',
    'structure_approved' => ':name is approved and cannot change. Make a revision instead.',
    'structure_archived' => ':name is archived.',
    'structure_waiting' => ':name is waiting for the Principal. Withdraw the request in My approvals to change it.',
    'structure_empty' => 'Add at least one fee head before asking for approval.',
    'structure_archived_heads' => 'These fee heads are archived: :names. Take them out of the structure first.',
    'structure_overlaps' => 'The approved structure :other charges the same students for :heads. A student can have each fee head from one structure only.',
    'revise_approved_only' => 'Only an approved structure that is not archived is revised. Change a draft directly.',
    'revision_exists' => 'There is already a revision of it: :name.',
    'copy_outside_year' => 'The installment :label would fall outside :year.',
    'head_unknown' => 'Choose a fee head from the list.',
    'head_not_in_structures' => ':name is a fine or a charge. Those are raised by rules and other modules, not by a fee structure.',
    'once_only' => ':name is charged once: choose "Once for the year".',
    'head_already_in' => ':name is already in this structure.',
    'amount_invalid' => 'Enter an amount in rupees greater than zero, such as 12500 or 12500.50.',
    'amount_too_small' => 'The amount is less than one rupee for each of the :count installments.',
    'no_terms' => ':year has no terms. Add them under Academic years, or choose another schedule.',
    'period_outside_year' => 'The period must be inside :year.',
    'period_end_before_start' => 'The period cannot end before it starts.',
    'due_after_period' => 'An installment cannot be due after its period ends.',
    'due_too_early' => 'An installment cannot be due more than three months before :year starts.',
    'period_overlaps' => 'The period overlaps the installment :label of the same fee head.',
    'last_installment' => 'This is the fee head\'s only installment. Take the fee head out of the structure instead.',

    // Each student's fees (decision 113).
    'option_not_offered' => 'Choose an optional fee head of the student\'s fee structures.',
    'option_outside_year' => 'Choose a day inside :year.',
    'option_ends_before_start' => 'The last day cannot be before the first.',
    'labels' => [
        'annual' => 'Annual',
        'once' => 'One-time',
        'quarter' => 'Quarter :n',
    ],
];
