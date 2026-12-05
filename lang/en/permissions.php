<?php

// One label per permission in the registry. A test fails if one is missing.
return [
    'modules' => [
        'access' => 'Roles and users',
        'audit' => 'Audit log',
        'sequences' => 'Number series',
        'approvals' => 'Approvals',
        'custom_fields' => 'Custom fields',
        'messaging' => 'Messages',
        'documents' => 'Documents',
        'platform' => 'Platform console',
    ],
    'access.role.view' => 'See roles and who holds them',
    'access.role.manage' => 'Create and change roles, and give them to people',
    'audit.log.view' => 'Search the audit log: who changed what, and when',
    'sequences.series.view' => 'See how admission, receipt and other numbers are written',
    'sequences.series.edit' => 'Change the format of number series and move them forward',
    'approvals.workflow.view' => 'See who approves what, and above which amounts',
    'approvals.workflow.edit' => 'Change who approves what, and above which amounts',
    'custom_fields.field.view' => 'See the extra fields this school has added to its forms',
    'custom_fields.field.manage' => 'Add, change, order and remove the extra fields on forms',
    'messaging.template.view' => 'See the wording of messages the school sends, and their provider details',
    'messaging.template.edit' => 'Change the wording of messages and record their DLT and WhatsApp approvals',
    'platform.organization.view' => 'See every organization and school on the platform, with their addresses and status',
    'platform.organization.manage' => 'Create organizations and schools, change their details and status, and manage their domains',
    'documents.template.view' => 'See the layout of documents the school prints: receipts, certificates, report cards',
    'documents.template.edit' => 'Change the layout of printed documents and go back to the default',
    'messaging.log.view' => 'See every message sent, to whom, on which channel, and what it cost',
    'messaging.wallet.view' => 'See SMS, WhatsApp and voice credit and how it was spent',
];
