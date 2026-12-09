<?php

// Default wording of the messages modules send (decision 65). A school can change it per channel and language.
// Placeholders are written {{ name }}.
return [
    'messaging' => [
        'no_credit' => [
            'in_app' => ['subject' => '{{ channel }} credit has run out', 'body' => 'Messages that should have gone by {{ channel }} are going by other channels instead. Ask Vidyamesh to add credit.'],
            'email' => ['subject' => '{{ channel }} credit has run out', 'body' => "Your school's {{ channel }} credit has run out. Messages that should have gone by {{ channel }} are going by other channels instead.\n\nAsk Vidyamesh to add credit."],
        ],
    ],
    'approvals' => [
        'waiting' => [
            'in_app' => ['subject' => 'Waiting for your approval', 'body' => '{{ requester }} asked: {{ title }}'],
            'email' => ['subject' => 'Waiting for your approval: {{ title }}', 'body' => "{{ requester }} asked for your approval:\n\n{{ title }}\n\nOpen My approvals in Vidyamesh to decide."],
        ],
        'approved' => [
            'in_app' => ['subject' => 'Approved: {{ title }}', 'body' => 'Your request was approved and has been carried out.'],
            'email' => ['subject' => 'Approved: {{ title }}', 'body' => "Your request was approved and has been carried out:\n\n{{ title }}"],
        ],
        'rejected' => [
            'in_app' => ['subject' => 'Not approved: {{ title }}', 'body' => '{{ decided_by }}: {{ comment }}'],
            'email' => ['subject' => 'Not approved: {{ title }}', 'body' => "Your request was not approved:\n\n{{ title }}\n\n{{ decided_by }} wrote: {{ comment }}"],
        ],
        'expired' => [
            'in_app' => ['subject' => 'Closed: {{ title }}', 'body' => 'The record changed while your request waited, so nothing was done. Ask again if it is still needed.'],
        ],
        'no_approver' => [
            'in_app' => ['subject' => 'Nobody can approve a step', 'body' => 'Nobody holds {{ role }}, so "{{ title }}" went to the Principal. Give the role to someone, or change the approval steps.'],
            'email' => ['subject' => 'Nobody can approve a step', 'body' => "Nobody here holds the role {{ role }}, so this request went to the Principal:\n\n{{ title }}\n\nGive the role to someone, or change the approval steps."],
        ],
    ],
    'fees' => [
        'receipt_issued' => [
            'email' => ['subject' => 'Fee receipt {{ number }}', 'body' => "Dear {{ name }},\n\n{{ entity }} has received {{ amount }} on {{ date }} towards the fees of {{ students }}. Receipt number: {{ number }}.\n\nYou can check the receipt here: {{ link }}\n\nThank you."],
            'sms' => ['body' => '{{ entity }}: received {{ amount }} on {{ date }} for {{ students }}. Receipt {{ number }}. Check: {{ link }}'],
            'whatsapp' => ['body' => 'Dear {{ name }}, {{ entity }} has received {{ amount }} on {{ date }} towards the fees of {{ students }}. Receipt number {{ number }}. Check it here: {{ link }}'],
        ],
        'cheque_bounced' => [
            'email' => ['subject' => 'Cheque {{ number }} was returned unpaid', 'body' => "Dear {{ name }},\n\nThe cheque {{ number }} for {{ amount }} given to {{ entity }} was returned unpaid by the bank on {{ date }} ({{ reason }}). Its receipt is cancelled, and the fees it paid are due again.\n\nAmount now due: {{ due }}. Please pay at the school's fee counter.\n\nThank you."],
            'sms' => ['body' => '{{ entity }}: cheque {{ number }} for {{ amount }} was returned unpaid on {{ date }} ({{ reason }}). Amount now due: {{ due }}.'],
            'whatsapp' => ['body' => 'Dear {{ name }}, the cheque {{ number }} for {{ amount }} given to {{ entity }} was returned unpaid on {{ date }} ({{ reason }}). Its receipt is cancelled. Amount now due: {{ due }}.'],
        ],
        'cash_difference' => [
            'in_app' => ['subject' => 'Counter cash differs', 'body' => '{{ cashier }} closed the counter on {{ date }}: {{ counted }} counted against {{ expected }} expected ({{ difference }}). Reason given: {{ reason }}'],
            'email' => ['subject' => 'Counter cash differs', 'body' => "{{ cashier }} closed the counter on {{ date }}.\n\nCash expected: {{ expected }}\nCash counted: {{ counted }}\nDifference: {{ difference }}\n\nReason given: {{ reason }}"],
        ],
        'controls_failed' => [
            'in_app' => ['subject' => 'The fee records and the books differ', 'body' => 'The nightly check of {{ date }} found {{ count }} differences between the fee records and the books: {{ checks }}. Vidyamesh has been told.'],
            'email' => ['subject' => 'The fee records and the books differ', 'body' => "The nightly check of {{ date }} found {{ count }} differences between the fee records and what Fees put in the books.\n\nChecks that differ: {{ checks }}\n\nThe Vidyamesh team has been told and will look into it. Please do not correct the books by hand until they reply."],
        ],
    ],
];
