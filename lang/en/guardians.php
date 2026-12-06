<?php

/*
| Guardians (decision 94).
*/

return [
    'title' => 'Guardians',
    'mobile_invalid' => 'Give a 10-digit Indian mobile number, such as 98400 12345.',
    'mobile_reason_needed' => 'Say why the mobile number is changing. It is kept in the audit log.',
    'state_unknown' => 'Choose a state from the list.',
    'pin_code' => 'A PIN code has 6 digits and does not start with 0.',
    'restriction_note_needed' => 'Say what the custody restriction is, such as the court order or the parent\'s instruction.',
    'guardian_unknown' => 'Choose a guardian from the list.',
    'already_linked' => ':guardian is already a guardian of :student.',
    'link_ended' => 'This guardian was unlinked, so the link no longer changes.',
    'pickup' => [
        'removed' => 'This pickup person was removed, so they no longer change.',
        'photo_invalid' => 'Upload the photo again: the file was not found or is not a pickup person\'s photo.',
        'past_date' => 'The last date is already past.',
    ],
];
