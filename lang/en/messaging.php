<?php

return [
    'channel_names' => ['sms' => 'SMS', 'whatsapp' => 'WhatsApp', 'voice' => 'Voice call'],
    'template_unknown' => 'There is no such message.',
    'template_placeholders' => 'The text uses {{ :names }}, which this message does not provide. It can use: :allowed.',
    'template_channel' => 'This message is not sent on that channel.',
    // By template key; a key's dots are levels here, as everywhere in the language files.
    'template_names' => [
        'messaging' => ['no_credit' => 'Message credit has run out'],
        'approvals' => [
            'waiting' => 'A request is waiting for approval',
            'approved' => 'Your request was approved',
            'rejected' => 'Your request was not approved',
            'expired' => 'Your request was closed as out of date',
            'no_approver' => 'Nobody can approve a step',
        ],
        'fees' => ['controls_failed' => 'The fee records and the books differ', 'receipt_issued' => 'Fee receipt', 'cheque_bounced' => 'Cheque returned unpaid', 'cash_difference' => 'Counter cash differs at day end'],
    ],
    'preferences_locked' => 'Messages of this kind cannot be switched off.',
];
