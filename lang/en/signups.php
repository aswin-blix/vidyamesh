<?php

/* Sign-up, verification and approval (decision 74). */

return [
    'code_wrong' => 'That code is wrong or has expired. Ask for a new one.',
    'too_many_files' => 'Too many files have been started for this sign-up.',
    'incomplete' => 'Confirm the mobile number and upload all three documents first.',
    'not_editable' => 'This sign-up has been sent and can no longer be changed.',
    'not_awaiting_review' => 'This sign-up is not waiting for a decision.',
    'same_address' => 'The organization and the school need different addresses.',
    'reason_approved' => 'Sign-up approved',
    'not_scanned' => 'This file has not been checked for viruses yet. Try again in a minute.',
    'pin_invalid' => 'Enter the six-digit PIN code.',
    'mobile_invalid' => 'Enter a ten-digit Indian mobile number.',
    'mail' => [
        'greeting' => 'Hello :name,',
        'ignore' => 'If you did not sign up for Vidyamesh, you can ignore this email.',
        'link_subject' => 'Continue your Vidyamesh sign-up for :organization',
        'link_line' => 'Thank you for signing up :organization for Vidyamesh. Open this link to confirm your email, confirm your mobile number and upload the documents we need:',
        'link_keep' => 'Keep this email: the link is your way back to the sign-up. Each new email has a fresh link, and the one before stops working.',
        'changes_subject' => 'Your Vidyamesh sign-up for :organization needs a change',
        'changes_line' => 'We have looked at the sign-up for :organization and need a change before we can approve it:',
        'changes_action' => 'Open this link to make the change and send the sign-up again:',
        'rejected_subject' => 'Your Vidyamesh sign-up for :organization',
        'rejected_line' => 'We are sorry: we cannot approve the sign-up for :organization. The reason:',
        'rejected_contact' => 'If you think this is a mistake, reply to this email.',
    ],
];
