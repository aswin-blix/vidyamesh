<?php

/*
| School setup (decision 78). Labels are in lang/{locale}/permissions.php.
| docs/architecture/08, Section 5, "School profile, branding, settings": Principal and
| School Admin change them, Vice Principal sees them.
| Legal entities and bank accounts (decision 79): Section 8, "Schools, legal entities, bank
| accounts": Chairman sees them, Group Admin changes them. Entities belong to every campus,
| so only organization roles change them; seeing them may also be given to a school role.
| Academic years and terms (decision 81): Section 5, "Academic years, terms, rollover".
| Closing a year is the matrix's A, for the Principal.
| Classes, streams, shifts, houses, rooms, and later sections, subjects and batches (decision 85):
| Section 5, "Classes, sections, subjects, batches". Nothing is deleted; archiving is the D.
| The school calendar (decision 89): Section 5, "Calendar and holidays". Entries are cancelled,
| never deleted; cancelling is the D.
*/

return [
    'school.profile.view' => ['levels' => ['school']],
    'school.profile.edit' => ['levels' => ['school']],
    'school.legal_entity.view' => ['levels' => ['organization', 'school']],
    'school.legal_entity.manage' => ['levels' => ['organization']],
    // Where the money settles: never by support signed in as someone, and the password is asked again.
    'school.academic_year.view' => ['levels' => ['school']],
    'school.academic_year.manage' => ['levels' => ['school']],
    'school.academic_year.close' => ['levels' => ['school']],
    'school.structure.view' => ['levels' => ['school']],
    'school.structure.manage' => ['levels' => ['school']],
    'school.structure.archive' => ['levels' => ['school']],
    'school.calendar.view' => ['levels' => ['school']],
    'school.calendar.manage' => ['levels' => ['school']],
    'school.calendar.cancel' => ['levels' => ['school']],
    'school.bank_account.manage' => ['levels' => ['organization'], 'sensitive' => true, 'impersonation' => false],
];
