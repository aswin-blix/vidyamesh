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
];
