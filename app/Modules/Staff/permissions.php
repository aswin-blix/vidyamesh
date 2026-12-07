<?php

/*
| Staff (decision 100). Labels are in lang/en/permissions.php.
| docs/architecture/08, Sections 5 and 6, row "Staff (profile)": V is `view`, C `create`, E `edit`,
| D is relieving (staff are never deleted). "V own" (teachers) comes with staff logins (part D).
| The directory (name, designation, department, photo, school mobile) is for the roles whose cell
| is "V (directory)" or a part of it: Receptionist, Gate Security, Librarian, Transport Manager,
| Store Manager, and every role with `view`.
*/

return [
    'staff.profile.view' => ['levels' => ['school']],
    'staff.profile.create' => ['levels' => ['school']],
    'staff.profile.edit' => ['levels' => ['school']],
    'staff.profile.relieve' => ['levels' => ['school']],
    'staff.directory.view' => ['levels' => ['school']],
    'staff.department.manage' => ['levels' => ['school']],
    // Decision 102: class teachers and the teachers of each section's subjects and of batches
    // (rows "Classes, sections, subjects, batches" and "Timetable"). Seeing them is `staff.profile.view`.
    'staff.allocation.manage' => ['levels' => ['school']],
    // The school's own custom fields on staff marked sensitive (decision 100, as decision 90 for students).
    // Decision 101: PAN and bank account, for salary and TDS; seen whole on request, each look logged.
    'staff.bank.view' => ['levels' => ['school'], 'sensitive' => true, 'impersonation' => false],
    'staff.sensitive_field.view' => ['levels' => ['school'], 'sensitive' => true, 'impersonation' => false],
];
