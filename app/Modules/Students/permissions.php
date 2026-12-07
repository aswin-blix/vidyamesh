<?php

/*
| Students (decision 90). Labels are in lang/{locale}/permissions.php.
| docs/architecture/08, Section 5 and 6, row "Students (profile)": the roles that see every
| student get `view`; roles limited to their class group, section or subjects get it with staff
| allocation (Phase 2 M3), and roles that see a part of the profile with their own modules.
| Admitting also enrols the student in a section (row "Enrollment, section transfer", C).
| Custom fields marked sensitive are shown only with `students.sensitive_field.view`.
| Part B (decision 92): `enrollment.edit` changes roll numbers, houses, subject choices, batch
| members and moves a student to another section (row "Enrollment, section transfer", E).
*/

return [
    'students.profile.view' => ['levels' => ['school']],
    // Decision 97: name, photo, admission number, class, section and roll only, for the roles whose
    // cell is "V (basic)" and the like: Cashier, Receptionist, Admission Counselor, Librarian, Nurse, Gate Security.
    'students.basic.view' => ['levels' => ['school']],
    // Decision 103: the profile of the students a teacher teaches: the sections they are class
    // teacher of or teach a subject in, and the batches they teach (document 08, "sec" and "sub").
    'students.own.view' => ['levels' => ['school']],
    'students.profile.create' => ['levels' => ['school']],
    'students.profile.edit' => ['levels' => ['school']],
    'students.enrollment.edit' => ['levels' => ['school']],
    // Decision 106: withdrawal, strike-off and re-admission (row "Withdrawal, strike-off, TC": C).
    'students.leaving.manage' => ['levels' => ['school']],
    // Decision 107: the TC register and the TCs' PDFs (row "Withdrawal, strike-off, TC": V). Asking
    // for a TC and for its cancellation is `leaving.manage`; the Principal approves both.
    'students.tc.view' => ['levels' => ['school']],
    // Decision 108: promoting, keeping back and passing out a section's students at the year's end,
    // and taking a promotion back (row "Academic years, terms, rollover": C and E).
    'students.promotion.manage' => ['levels' => ['school']],
    // Decision 109: printing the Admission and Withdrawal Register and the TC register, every
    // student's details on paper; never on someone's behalf in a support session.
    'students.registers.print' => ['levels' => ['school'], 'impersonation' => false],
    // Decision 95: medical details, for the Nurse and the Principal; each showing is logged.
    'students.medical.view' => ['levels' => ['school'], 'sensitive' => true, 'impersonation' => false],
    'students.medical.edit' => ['levels' => ['school'], 'sensitive' => true, 'impersonation' => false],
    'students.sensitive_field.view' => ['levels' => ['school'], 'sensitive' => true, 'impersonation' => false],
    // Decision 96: the full Aadhaar number, where the school keeps it; each showing is logged.
    'students.aadhaar.view_full' => ['levels' => ['school'], 'sensitive' => true, 'impersonation' => false, 'feature' => 'full_aadhaar'],
];
