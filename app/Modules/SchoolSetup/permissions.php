<?php

/*
| School setup (decision 78). Labels are in lang/{locale}/permissions.php.
| docs/architecture/08, Section 5, "School profile, branding, settings": Principal and
| School Admin change them, Vice Principal sees them.
| Legal entities and bank accounts (decision 79): Section 8, "Schools, legal entities, bank
| accounts": Chairman sees them, Group Admin changes them. Entities belong to every campus,
| so only organization roles change them; seeing them may also be given to a school role.
*/

return [
    'school.profile.view' => ['levels' => ['school']],
    'school.profile.edit' => ['levels' => ['school']],
    'school.legal_entity.view' => ['levels' => ['organization', 'school']],
    'school.legal_entity.manage' => ['levels' => ['organization']],
    // Where the money settles: never by support signed in as someone, and the password is asked again.
    'school.bank_account.manage' => ['levels' => ['organization'], 'sensitive' => true, 'impersonation' => false],
];
