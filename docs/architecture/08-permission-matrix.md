# 08 – Role and Permission Matrix

Phase 0 deliverable 8. What each default role may do. Schools can edit these roles and create their own; this matrix is what a new school starts with, and it is the source for the role templates in `app/Platform/Access/role_templates.php`.

Updated 06/12/2026 to match decisions 43–47, 56, 63, 64, 72, 78–81, 85, 89 and 90. Section 11 lists the permission keys that exist in code today; the rest of the matrix is the design for areas not built yet.

## 1. How permissions work

- A permission is named `module.resource.action`, for example `fees.receipt.cancel`.
- Standard actions: **V** view, **C** create, **E** edit, **D** delete (soft delete or cancel; never a hard delete of financial or academic records), **A** approve, **X** export.
- A role is a set of permissions, stored in our own tables (`permissions`, `roles`, `role_permissions`, `role_assignments`), not `spatie/laravel-permission` (decision 43). Roles are held through a membership, and a role and its membership must be in the same scope (decision 44). A person's effective permissions in a school are the active membership's roles plus their organization roles; on the admin host, their platform roles. `PermissionResolver` works them out once per request, with no Redis cache (decision 47).
- **A permission says what kind of thing a user may do. A Policy then decides which records.** The scope rules in Section 2 are enforced in Policies (extending `App\Platform\Access\Policies\Policy`) and cannot be switched off by editing a role.
- Each area declares its permissions in its own `permissions.php` (`app/Platform/<Area>/permissions.php`, later `app/Modules/<Module>/permissions.php`), with the levels where a role may include it (platform, organization, school) and whether it is sensitive. Labels are in `lang/en/permissions.php`. `php artisan access:sync` brings the `permissions` table and the default roles in step with the code (decision 45).
- Tests check that every permission is named `module.resource.action` and has a label, that the catalogue matches the code, and that the role templates name only registered permissions. The route-coverage test (every route has a permission or a policy) and the generated role × endpoint test (Section 10) are not built yet.
- A person can grant only permissions they hold, and cannot give a role containing a permission they lack. A change that would leave a school or organization with nobody holding `access.role.manage` is refused (decision 46).
- Never check member types or role names in code; check permissions.

## 2. Record-level scope rules

| Code | Rule | Applies to |
|---|---|---|
| **all** | Every record in the school | Leadership, office roles |
| **grp** | Only the class groups assigned to the user | Academic Coordinator |
| **sec** | Only sections where the user is class teacher | Class Teacher |
| **sub** | Only the sections and subjects the user teaches | Subject Teacher |
| **own** | Only the user's own records | Staff self-service, Student |
| **kid** | Only the user's linked children, and only what is published | Parent |
| **ses** | Only payments in the user's own cashier session | Cashier |

## 3. Sensitive permissions

These are never included in a role by implication. Each is a separate permission, granted explicitly, and every use is written to the audit log. A permission is marked `'sensitive' => true` in its `permissions.php`, and the role editor shows the mark. Of the list below, `access.role.manage`, `access.impersonation.view`, `data.export.personal`, `school.bank_account.manage`, `students.sensitive_field.view`, `students.medical.view`, `students.medical.edit`, `students.aadhaar.view_full`, `staff.sensitive_field.view` and `staff.bank.view` exist today; `platform.organization.manage`, `platform.subscription.manage`, `platform.signup.approve` and `platform.impersonation.start` (Section 9) are also marked sensitive. Every role change and every console change is written to the audit log with old and new values; each showing of a student's medical details is logged as `student_medical.viewed` (decision 95), and of a full Aadhaar number as `student.aadhaar_viewed` (decision 96); other sensitive permissions change records, and each change is already logged.

| Permission | Default holders |
|---|---|
| `students.medical.view` / `.edit` | Nurse, Principal (decision 95; the Nurse reaches a student's page with her basic view, part E); Class Teacher sees allergies and emergency contact only (M3) |
| `students.counselling.view` / `.edit` | Counselor only |
| `students.discipline.view` / `.edit` | Principal, Vice Principal, Academic Coordinator |
| `students.aadhaar.view_full` | School Admin: only where the school keeps the full number (the part `full_aadhaar`, decision 96); each showing logged |
| `students.sensitive_field.view` | Principal, School Admin: students' custom fields marked sensitive (decision 90) |
| `staff.salary.view` | HR Manager, Accountant, Principal |
| `staff.bank.view` | HR Manager, Accountant, and the Principal so that someone in the school can give those two roles (decision 101): staff PAN and bank accounts, each showing logged as `staff.financial_viewed`, changed with the password asked again |
| `safety.concern.view` | The designated child-protection officer only |
| `data.export.personal` | School Admin, Principal (every export logged with row count and filter). The Students list's export needs it with `students.profile.view` (decision 97) |
| `fees.allocation.override` | Accountant: choose which dues a counter payment settles instead of the school's order (decision 120) |
| `access.role.manage` | School Admin, Principal; Group Admin (organization); Super Admin (platform) |
| `access.impersonation.view` | School Admin, Principal: the school's own list of support sessions (decision 76) |
| `school.bank_account.manage` | Group Admin (organization): where the organization's money settles (decision 79) |

## 4. Maker-checker

The person who requests cannot approve their own request, even if their role holds both permissions.

| Action | Maker | Checker (default) | Default threshold |
|---|---|---|---|
| Receipt cancellation | Cashier | Accountant | Always |
| Refund | Cashier, Accountant | Accountant ≤ ₹10,000; Principal above | Always |
| Fee structure (decision 112) | Accountant | Principal | Always; approved is final, a change is a revision |
| Concession (decision 114) | Accountant, School Admin | Principal | ₹5,000 or more off the student's year; below it, approved at once and recorded |
| Waiver of a fine or charge (decision 117) | Accountant (the Cashier from M4, with the counter) | Accountant | Above ₹500; at or below, approved at once |
| Write-off (decision 117) | Accountant | Principal | Always |
| Manual accounting voucher | Accountant | Principal or second Accountant | Above ₹25,000 |
| Attendance edit after lock | Class Teacher | Academic Coordinator or Principal | Always |
| Name, date of birth, category correction | School Admin | Principal | Always |
| TC issue and TC cancellation | School Admin | Principal | Always |
| Marks change after publish | Exam Controller | Principal | Always |
| Payroll finalisation | HR Manager | Principal | Always |
| Purchase order | Store Manager | Accountant, then Principal above ₹50,000 | Always |

Thresholds are school settings.

The approvals engine is built (Phase 1b M1, decision 63): each module names its workflow's steps by role template, and a school changes them under `approvals.workflow.edit`. Deciding a request needs no permission of its own; the current step names who may decide it, and nobody approves their own request. The first live row is "Name, date of birth, category correction" (`students.correction`, decision 98): the maker is anyone with `students.profile.edit`, the default checker the Principal. "TC issue and TC cancellation" is live too (`students.transfer_certificate` and `students.tc_cancellation`, decision 107): the maker holds `students.leaving.manage`, the default checker is the Principal. The others come with their modules.

## 5. School roles – leadership and academic

Cell format: actions, then scope. A dash means no access.

| Resource | Principal | Vice Principal | School Admin | Academic Coordinator | Class Teacher | Subject Teacher | Exam Controller |
|---|---|---|---|---|---|---|---|
| **Setup** | | | | | | | |
| School profile, branding, settings (custom fields: `custom_fields.field.*`) | VE | V | VCE | — | — | — | — |
| Modules the school uses (decision 80) | VE | — | VE | — | — | — | — |
| Academic years, terms, rollover | VCEA | V | VCE | V | — | — | V |
| Classes, sections, subjects, batches | VCED | VCE | VCED | VCE grp | V sec | V sub | V |
| Calendar and holidays | VCED | VCED | VCED | VCE | V | V | V |
| Roles and users (`access.role.*`) | VCED | V | VCED | — | — | — | — |
| Number series, templates, workflows (`sequences.series.*`, `approvals.workflow.*`, `documents.template.*`) | VE | V | VCED | — | — | — | — |
| **People** | | | | | | | |
| Students (profile) | VCEX all | VEX all | VCEDX all | VE grp | VE sec | V sub | V all |
| Enrollment, section transfer | VCEA | VCE | VCE | VCE grp | V sec | — | V |
| Withdrawal, strike-off, TC | VCA | V | VC | V | V sec | — | — |
| Guardians | VCE | VE | VCED | V grp | V sec | V sub (name and in-app contact only) | — |
| Staff (profile) | VCEDX | VE | VCEDX | V | V own | V own | V |
| Import and bulk update | VC | — | VC | — | — | — | — |
| ID cards and certificates | VCA | VC | VC | V | VC sec (request) | — | — |
| **Daily operations** | | | | | | | |
| Student attendance | VEX all | VEX all | VX all | VE grp | VCE sec | VC sub (period-wise) | V |
| Attendance edit approval | A | A | — | A grp | — | — | — |
| Student leave requests | VA | VA | V | VA grp | VA sec | — | — |
| Circulars and announcements | VCEDA | VCED | VCED | VCE grp | VC sec | VC sub | VC |
| Emergency broadcast | C | C | C | — | — | — | — |
| Message templates and credits (`messaging.*`) | VE | V | VCED | — | — | — | — |
| Homework and class log | VX | VX | V | V grp | VCED sec | VCED sub | — |
| Timetable and substitution | VCED | VCED | V | VCED grp | V sec | V own | V |
| **Fees and finance** | | | | | | | |
| Fee structures and heads | VA | V | V | — | — | — | — |
| Student ledger and dues | VX | V | V | — | V sec (paid or due only) | — | V (dues status only) |
| Collect payment | — | — | — | — | — | — | — |
| Concessions | VA | V | VC | — | — | — | — |
| Refunds and cancellations | VA | — | — | — | — | — | — |
| Finance reports and books | VX | — | — | — | — | — | — |
| **Examinations** | | | | | | | |
| Assessment setup, grade scales | VA | VCE | V | VCE grp | V | V | VCED |
| Exam schedule, hall tickets | VA | VCE | V | VCE grp | V sec | V sub | VCED |
| Mark entry | V | V | — | V grp | VCE sec (own subjects) | VCE sub | VE all |
| Mark verification and lock | A | A | — | A grp | — | — | A |
| Publish results | A | — | — | — | — | — | C |
| Report cards and remarks | VX | VX | V | VE grp | VCE sec | V sub | VCEX |
| **Other** | | | | | | | |
| Approvals inbox | Own queue | Own queue | Own queue | Own queue | Own queue | — | Own queue |
| Reports and dashboards | All | Academic | Admin | grp | sec | sub | Exams |
| Audit log (`audit.log.view`) | V | — | V | — | — | — | — |
| Compliance tracker | VCE | V | VCED | — | — | — | — |

## 6. School roles – finance, office, and operations

| Resource | Accountant | Cashier | Receptionist | Admission Counselor | HR Manager | Librarian | Transport Manager | Hostel Warden | Store Manager | Nurse | Gate Security | Counselor |
|---|---|---|---|---|---|---|---|---|---|---|---|---|
| Students (profile) | V | V (name, class, guardians) | V (basic) | V (basic) | — | V (basic) | V (allocated) | V (boarders) | — | V (basic + medical) | V (photo, class, pickup list) | V all |
| Guardians | V | V | V | VCE (applicants) | — | — | V (contact) | V (contact) | — | V (contact) | V (pickup) | V |
| Staff (profile) | V | — | V (directory) | — | VCEDX | V (members) | V (drivers) | — | V (assignees) | — | V (directory) | — |
| Fee heads, structures, late fee rules | VCED | V | — | V | — | — | V (transport heads) | V (hostel heads) | — | — | — | — |
| Student fee plan, demands | VCE | V | — | V (applicants) | — | — | — | — | — | — | — | — |
| Collect payment, issue receipt | VC | VC ses | — | VC (application fee) | — | — | — | — | — | — | — | — |
| Receipt cancellation | CA | C ses | — | — | — | — | — | — | — | — | — | — |
| Concessions | VC | V | — | — | — | — | — | — | — | — | — | — |
| Refunds | VCA | C | — | — | — | — | — | — | — | — | — | — |
| Cheques, day-end closing | VEA | VC ses | — | — | — | — | — | — | — | — | — | — |
| Gateway settings and reconciliation | VE | — | — | — | — | — | — | — | — | — | — | — |
| Chart of accounts, vouchers, statements | VCEX | — | — | — | — | — | — | — | — | — | — | — |
| Period lock, year-end closing | C (Principal approves) | — | — | — | — | — | — | — | — | — | — | — |
| Finance reports | VX | V ses | — | — | — | — | — | — | — | — | — | — |
| Charges to a student (own module) | VC | — | — | — | — | C (fines) | C | C | C (sales) | — | — | — |
| Circulars | VC (fee notices) | — | VC | VC (applicants) | VC (staff) | VC (members) | VC (bus users) | VC (boarders) | — | — | — | — |
| Enquiries and applications | — | — | VC | VCEDX | — | — | — | — | — | — | — | — |
| Visitors, gate pass, registers | — | — | VCE | — | — | — | — | — | — | — | VCE | — |
| Staff attendance and leave | V | own | own | own | VCEA | own | own | own | own | own | own | own |
| Payroll | VA (postings) | — | — | — | VCE | — | — | — | — | — | — | — |
| Library | — | — | — | — | — | VCEDX | — | — | — | — | — | — |
| Transport | — | — | — | — | — | — | VCEDX | — | — | — | V (bus list) | — |
| Hostel | — | — | — | — | — | — | — | VCEDX | — | — | — | — |
| Inventory and purchase | VA | — | — | — | — | — | — | — | VCEDX | — | — | — |
| Infirmary and medical | — | — | — | — | — | — | — | — | — | VCEX | — | — |
| Counselling notes | — | — | — | — | — | — | — | — | — | — | — | VCE |
| Approvals inbox | Own queue | — | — | — | Own queue | — | Own queue | Own queue | — | — | — | — |

Every staff role also has self-service: own profile, own attendance and leave, own payslips, own devices and sessions. Devices, sessions, password and two-step sign-in are built and need no permission (document 07).

The Bus Conductor template (boarding on their own bus) exists but has no column yet; its cells are set with the transport module.

An **Auditor** role has view and export on fees, receipts, and all accounting, and nothing else. It is given for a limited period.

## 7. End users

| Resource | Parent / Guardian (kid) | Student (own) | Alumni (own) |
|---|---|---|---|
| Profile | V; request corrections | V | V; edit contact details |
| Attendance | V; apply for leave | V | — |
| Timetable, homework, class log | V | V; submit homework | — |
| Results and report cards | V after publish (and not withheld) | V after publish | V own past report cards |
| Fees | V dues and receipts; pay; download certificates | V dues (if school allows) | — |
| Circulars and messages | V; acknowledge; message teachers in office hours | V; acknowledge | V alumni notices |
| PTM | Book slots | — | — |
| Transport | V route and bus status (with consent) | V | — |
| Library | V borrowed books | V; reserve | — |
| Service requests | C; V own | — | C (certificates) |
| Consents and data requests | VC | — | VC |
| Medical | V own child's; request changes | — | — |

Parents never see other families, class rank (unless the school turns ranking on), teachers' phone numbers, or anything not yet published.

## 8. Organization roles

These apply inside every school of the organization.

| Resource | Chairman / Trustee | Group Admin |
|---|---|---|
| Consolidated dashboards and reports | VX | VX |
| Any school's data | V (no sensitive permissions) | V; E for setup and people |
| Schools, legal entities, bank accounts | V | VCE |
| Fee policy templates, shared masters | V | VCED; push to campuses |
| Inter-campus student and staff transfer | V | CA |
| Organization users and roles (`access.role.*`) | V | VCED |
| Audit log of the organization and its schools (`audit.log.view`) | V | V |
| Subscription and invoices (`billing.subscription.view`; paying comes with SaaS billing) | V | V; pay |
| Books of account across entities | VX | VX |
| Approvals | Final approver where a workflow names the organization | Own queue |
| Collect money, mark attendance, enter marks | — | — |

Organization roles are deliberately unable to do daily operational work in a school. To do so, the person is given a school role as well.

## 9. Platform roles

Used only on the admin host, with 2FA: the console refuses platform staff until two-step sign-in is set up (document 07). Keys are named `platform.<resource>.<action>` and live in `app/Platform/Console/permissions.php` (decision 72). Platform roles are managed in the Super Admin console, not through the school API (decision 46).

| Resource | Super Admin | Platform Support | Platform Finance | Channel Partner |
|---|---|---|---|---|
| Organizations and schools (`platform.organization.view` / `.manage`, includes schools and domains) | VCEDA | V | V | V (own referrals; nothing until referrals exist, decision 72) |
| Sign-ups (`platform.signup.view` / `.approve`; approve includes asking for changes and rejecting, decision 74) | VA | V | — | C (refer; nothing until referrals exist) |
| Plans, features, limits (`platform.plan.view` / `.manage`) | VCED | V | V | — |
| Subscriptions and feature overrides (`platform.subscription.view` / `.manage`) | VCED | V | VCE | V (own referrals; nothing until referrals exist) |
| SaaS invoices and payments | VCEX | — | VCEX | V commission |
| Credit wallets | VCE | V | VCE | — |
| Implementation tracker (`platform.implementation.view` / `.manage`, decision 75) | VE | VE | V | V (own referrals; nothing until referrals exist) |
| Impersonation (`platform.impersonation.start`, sensitive; includes ending a session, decision 76) | C (reason, time limit) | C (reason, time limit) | — | — |
| Support tickets | VCE | VCE | V (billing) | C |
| Master data, platform settings | VCED | V | — | — |
| Platform audit log (`audit.log.view` at platform level) | V | — | — | — |
| Platform roles (`access.role.view` / `.manage`) | VCED | V | — | — |
| School data without impersonation | — | — | — | — |

No platform role can read a school's data except through an impersonation session, which the school can see in its own log.

During a session some permissions are not held at all, on the server and in the screen: a module marks them `'impersonation' => false` in its `permissions.php`. Modules that collect or refund money, export personal data or show unmasked identifiers do so when they are built. Approving and rejecting, sensitive custom fields, and the person's own password, two-step sign-in, devices and school switching are refused whatever the role (decision 76).

## 10. From matrix to code

1. Each cell becomes permission names in the module's `permissions.php`.
2. The role templates are data in `app/Platform/Access/role_templates.php`, because new schools and organizations are provisioned at run time (by the Super Admin console), not only by seeders. Each new school gets a copy of the school templates, each organization a copy of the organization templates, and the platform one copy of the platform templates. A template granting an unregistered permission is refused (decision 45).
3. For every role, a generated Pest test logs in as that role and calls every endpoint, asserting allowed or 403 according to the matrix. Not built yet; today each area has its own tests of who is allowed and who gets 403.
4. Changes to a default role in a later release are applied to schools only if the school has not edited that role; otherwise the school admin is shown the difference and chooses. The first half is built (`access:sync`): an unedited copy follows its template, an edited copy is left alone. Showing the school admin the difference is not built yet.

## 11. Permission keys in code today

The areas built so far and the keys they registered. "Row" is the matrix row the grants follow.

| Permission | Levels | Row | Granted by default to |
|---|---|---|---|
| `access.role.view` | platform, organization, school | Roles and users | Principal, Vice Principal, School Admin; Chairman, Group Admin; Super Admin, Platform Support |
| `access.role.manage` (sensitive) | platform, organization, school | Roles and users | Principal, School Admin; Group Admin; Super Admin |
| `audit.log.view` | platform, organization, school | Audit log | Principal, School Admin; Chairman, Group Admin (the organization's own entries and every school's); Super Admin (the platform log) |
| `sequences.series.view` | school | Number series, templates, workflows | Principal, Vice Principal, School Admin (decision 56) |
| `sequences.series.edit` | school | Number series, templates, workflows | Principal, School Admin (decision 56) |
| `approvals.workflow.view` | school | Number series, templates, workflows | Principal, Vice Principal, School Admin |
| `approvals.workflow.edit` | school | Number series, templates, workflows | Principal, School Admin |
| `documents.template.view` | school | Number series, templates, workflows | Principal, Vice Principal, School Admin |
| `documents.template.edit` | school | Number series, templates, workflows | Principal, School Admin |
| `school.profile.view` | school | School profile, branding, settings | Principal, Vice Principal, School Admin (decision 78) |
| `school.module.view` | school | Modules the school uses | Principal, School Admin (decision 80) |
| `school.module.manage` | school | Modules the school uses | Principal, School Admin; switching off needs a reason, and is refused while another module needs it or work is unfinished (decision 80) |
| `school.legal_entity.view` | organization, school | Schools, legal entities, bank accounts | Chairman, Group Admin; numbers masked (decision 79) |
| `school.legal_entity.manage` | organization | Schools, legal entities, bank accounts | Group Admin (decision 79) |
| `school.bank_account.manage` (sensitive; not during support sessions) | organization | Schools, legal entities, bank accounts | Group Admin; the password is asked again (decision 79) |
| `school.profile.edit` | school | School profile, branding, settings | Principal, School Admin; includes the logo, letterhead, signature, stamp and colour (decision 78) |
| `school.academic_year.view` | school | Academic years, terms, rollover | Principal, Vice Principal, School Admin, Academic Coordinator, Exam Controller (decision 81) |
| `school.academic_year.manage` | school | Academic years, terms, rollover | Principal, School Admin: add and change years and terms, activate a year, choose the current year (decision 81) |
| `school.academic_year.close` | school | Academic years, terms, rollover | Principal: the matrix's A; a closed year cannot be changed (decision 81) |
| `imports.batch.run` | school | Import and bulk update | Principal, School Admin, Accountant (decision 119, for the opening fee balances); each importer also needs its own permission, and support staff signed in as someone may import (decision 84) |
| `data.export.personal` (sensitive; not during support sessions) | school | Sensitive permissions (Section 3) | School Admin, Principal; every export is audited with its filter and row count (decision 84) |
| `school.structure.view` | school | Classes, sections, subjects, batches | Principal, Vice Principal, School Admin, Academic Coordinator, Class Teacher, Subject Teacher, Exam Controller; school-wide, as the list of classes says nothing private (decision 85) |
| `school.structure.manage` | school | Classes, sections, subjects, batches | Principal, Vice Principal, School Admin: add and change. The Academic Coordinator's VCE for their class group waits for class groups (Phase 2 M3) (decision 85) |
| `school.structure.archive` | school | Classes, sections, subjects, batches | Principal, School Admin: the matrix's D; nothing is deleted, an item is archived and can be brought back (decision 85) |
| `school.calendar.view` | school | Calendar and holidays | Principal, Vice Principal, School Admin, Academic Coordinator, Class Teacher, Subject Teacher, Exam Controller (decision 89) |
| `school.calendar.manage` | school | Calendar and holidays | Principal, Vice Principal, School Admin, Academic Coordinator: add and change entries and the weekly offs; the coordinator's is school-wide until class groups (Phase 2 M3) (decision 89) |
| `school.calendar.cancel` | school | Calendar and holidays | Principal, Vice Principal, School Admin: the matrix's D; an entry is called off, never deleted (decision 89) |
| `staff.profile.view` | school | Staff (profile) | Principal, Vice Principal, School Admin, Academic Coordinator, Exam Controller, Accountant, HR Manager (decision 100) |
| `staff.profile.create` | school | Staff (profile) | Principal, School Admin, HR Manager |
| `staff.profile.edit` | school | Staff (profile) | Principal, Vice Principal, School Admin, HR Manager |
| `staff.profile.relieve` | school | Staff (profile), the matrix's D | Principal, School Admin, HR Manager: staff are relieved, never deleted |
| `staff.directory.view` | school | Staff (profile), "V (directory)" and its parts | Receptionist, Gate Security, Librarian, Transport Manager, Store Manager, and every role with `staff.profile.view`: name, designation, department, mobile number and photo of working staff |
| `staff.department.manage` | school | Staff (profile) | Principal, School Admin, HR Manager: departments and designations |
| `staff.allocation.manage` | school | Classes, sections, subjects, batches; Timetable | Principal, Vice Principal, School Admin: class teachers and the teachers of each section's subjects and of batches (decision 102). The Academic Coordinator's, for their class group, comes with class groups |
| `staff.sensitive_field.view` | school | Staff (profile) | Principal, School Admin, HR Manager (sensitive): staff custom fields marked sensitive |
| `staff.bank.view` | school | Staff (profile) | HR Manager, Accountant, Principal (sensitive; never during a support session): PAN and bank account (decision 101). Qualifications and documents are seen with `staff.profile.view` and changed with `staff.profile.edit` |
| `students.profile.view` | school | Students (profile) | Principal, Vice Principal, School Admin, Exam Controller, Accountant, Counselor: the roles whose cell is "V all". Roles limited to a class group, section or subjects get it with staff allocation (Phase 2 M3); roles that see part of a profile with their own modules or part E (decision 90) |
| `students.basic.view` | school | Students (profile), "V (basic)" and its parts | Cashier, Receptionist, Admission Counselor, Librarian, Nurse, Gate Security, and every role with `students.profile.view`: the list and a student's page with name, photo, admission number, gender, class, section and roll number only (decision 97) |
| `students.own.view` | school | Students (profile), "sec" and "sub" | Class Teacher, Subject Teacher, and every role with `students.profile.view`: the profile of the students they teach, from their teaching allocations (decision 103). The class teacher's changes ("VE sec") come with attendance |
| `students.profile.create` | school | Students (profile); Enrollment, section transfer | Principal, School Admin: admitting also enrols the student in a section of a year (decision 90) |
| `students.profile.edit` | school | Students (profile) | Principal, Vice Principal, School Admin; includes the photo. A change of name, date of birth or category goes to the Principal for approval (decision 98); this permission also sets one field for several students at once (bulk update) |
| `students.enrollment.edit` | school | Enrollment, section transfer (E) | Principal, Vice Principal, School Admin: roll numbers, houses, subject choices, batch members and moving to another section of the class; seeing them is `students.profile.view`. The Academic Coordinator's, for their class group, comes with class groups (M3) (decision 92) |
| `students.leaving.manage` | school | Withdrawal, strike-off, TC (C) | Principal, School Admin: withdraw a student or strike them off on a date for a reason, and re-admit them (decision 106); ask for a TC and for its cancellation, which the Principal approves (decision 107). The history is seen with `students.profile.view` |
| `students.tc.view` | school | Withdrawal, strike-off, TC (V) | Principal, Vice Principal, School Admin: the TC register and the TCs' PDFs (decision 107). The Academic Coordinator's and the class teacher's, for their own students, come with class groups and attendance |
| `students.promotion.manage` | school | Academic years, terms, rollover (C, E) | Principal, School Admin: promote, keep back and pass out a section's students into the next year, and take a promotion back (decision 108). The rollover's other steps use their own permissions: copying needs `school.structure.manage` and `staff.allocation.manage`, opening and choosing the year `school.academic_year.manage`, closing it `school.academic_year.close` |
| `students.registers.print` (not during support sessions) | school | Withdrawal, strike-off, TC (V) | Principal, Vice Principal, School Admin: print the Admission and Withdrawal Register and the TC register (decision 109) |
| `accounting.books.view` | school, organization | Chart of accounts, vouchers, statements (V); Finance reports and books (V); Books of account across entities (V) | Accountant, Principal, Auditor; Chairman, Group Admin: each entity's books, chart of accounts, years and locked months (decision 110). The organization roles' screen on the organization's address comes with the consolidated reports (Phase 4b) |
| `accounting.books.manage` | school | Chart of accounts, vouchers, statements (C, E) | Accountant: set up an entity's books from the template, add and change accounts, add the next year (decision 110) |
| `accounting.period.lock` | school | Period lock, year-end closing (C, the Principal approves) | Accountant: ask to lock a month that has ended; the lock is made when the Principal approves (workflow `books.period_lock`, decision 110) |
| `fees.setup.view` | school | Fee structures and heads (V); Fee heads, structures, late fee rules (V) | Accountant, Cashier, Admission Counselor, Principal, Vice Principal, School Admin, Auditor: fee groups and fee heads (decision 111), fee structures and their installments (decision 112), kinds of concession and late fee rules with what each would charge (decision 114). The Transport Manager's and Hostel Warden's, for their own heads, come with those modules |
| `fees.setup.manage` | school | Fee heads, structures, late fee rules (C, E, D) | Accountant: add and change fee groups and fee heads, add the usual heads, archive and bring back; nothing is deleted (decision 111). Fee structures: add and change drafts and their installments, ask the Principal to approve (workflow `fees.structure_approval`), revise, copy into a year, archive (decision 112). Kinds of concession and late fee rules: add, change, archive and bring back (decision 114) |
| `fees.plan.view` | school | Student fee plan, demands (V); Student ledger and dues (V) | Accountant, Cashier, Principal, Vice Principal, School Admin, Auditor: each student's fees for the year, the structures that apply and from when, and each installment with what is charged and why (decision 113). The Admission Counselor's (applicants), the Class Teacher's and Exam Controller's (dues status) come with admissions and the ledger |
| `fees.plan.manage` | school | Student fee plan, demands (C, E) | Accountant: which optional fee heads a student takes, from and until when (decision 113). Plans themselves follow the approved structures and the student's year; nobody writes them by hand |
| `fees.concession.view` | school | Concessions (V) | Accountant, Cashier, Principal, Vice Principal, School Admin, Auditor: the year's concessions and where each stands, and a student's on their fees page (decision 114) |
| `fees.concession.request` | school | Concessions (C, A) | Accountant, School Admin: give a student a concession, approved at once below ₹5,000 of the year or by the Principal (workflow `fees.concession`); end an approved one after a day, with a reason (decision 114) |
| `fees.charge.create` | school | Charges to a student (C) | Accountant: charge a student by hand on a charge or fine head, and cancel such a charge while unpaid (decision 117). Other modules charge through the charge posting API under their own permissions |
| `fees.late_fee.assess` | school | Late fee rules (C) | Accountant: charge the year's late fees now (decision 117) |
| `fees.waiver.request` (not during support sessions) | school | Approvals: waiver (C) | Accountant: ask to waive a fine or charge, approved at once at or below ₹500, above it by another Accountant (workflow `fees.waiver`, decision 117). The Cashier gets it with the counter (M4) |
| `fees.write_off.request` (not during support sessions) | school | Approvals: write-off (C) | Accountant: ask to write off what is left of a due as a bad debt; the Principal approves (workflow `fees.write_off`, decision 117) |
| `fees.opening.import` (not during support sessions) | school | Import and bulk update | Accountant: import what students owed before the school moved to Vidyamesh, as dues of their current year (importer `fee_opening_balances`, with `imports.batch.run`; decision 119) |
| `fees.payment.collect` (not during support sessions) | school | Fee collection (C); Collect fees | Accountant, Cashier: open one's counter session, find a student and their family's dues, take a payment and issue its receipt; with it, the receipts of one's own sessions (scope ses) (decision 120). Not in the School Admin's or Principal's templates, so neither can give the Cashier role (decision 46); see decision 120 |
| `fees.allocation.override` (sensitive; not during support sessions) | school | Sensitive permissions (Section 3); Collect fees | Accountant: choose the dues a counter payment settles (decision 120) |
| `fees.receipt.view` | school | Fee receipts (V) | Accountant, Principal, Auditor: every receipt between two days and its PDF (decision 120) |
| `fees.receipt.cancel` (not during support sessions) | school | Receipt cancellation (C) | Accountant, Cashier: ask to cancel a receipt with a reason; the Cashier only those of their own sessions. Another Accountant approves (workflow `fees.receipt_cancellation`, Section 4; decision 121) |
| `fees.cheque.view` | school | Cheques, day-end closing (V) | Accountant, Principal, Auditor: every cheque and draft in the register. A Cashier sees those of their own sessions with `fees.payment.collect` (scope ses; decision 122) |
| `fees.cheque.manage` (not during support sessions) | school | Cheques, day-end closing (E) | Accountant: deposit cheques into a bank account of their entity, and record them cleared or bounced, with the bounce charge (decision 122) |
| `fees.closing.view` | school | Cheques, day-end closing (V) | Accountant, Principal, Auditor: every counter session's closing (cash expected, counted, the difference and its reason) and the cash deposits. A Cashier closes and sees their own sessions with `fees.payment.collect` (scope ses; decision 123) |
| `fees.cash.deposit` (not during support sessions) | school | Cheques, day-end closing (E) | Accountant: record counter cash deposited in a bank account of its entity, with the slip; hears of every difference in the cash counted at close (decision 123) |
| `fees.gateway.manage` (sensitive; not during support sessions) | school | Gateway settings and reconciliation (VE) | Accountant: connect each legal entity's own payment gateway account with its keys (checked with the gateway, kept encrypted, never shown again, asked with the password again), change them, or stop online payments (decision 124). Reconciliation joins with M5 part C |
| `students.medical.view`, `students.medical.edit` (sensitive; not during support sessions) | school | Sensitive permissions (Section 3); Infirmary and medical | Nurse, Principal: a student's medical details, encrypted; each showing is logged (decision 95) |
| `students.sensitive_field.view` (sensitive; not during support sessions) | school | Sensitive permissions (Section 3) | Principal, School Admin: students' custom fields marked sensitive (decision 90) |
| `guardians.profile.view` | school | Guardians | Principal, Vice Principal, School Admin, Accountant, Counselor: guardians, their children here and the family view. Class group, section and subject roles get it with staff allocation (M3); Cashier, Receptionist and the operations roles with their own modules (decision 94) |
| `guardians.own.view` | school | Guardians, "V sec" | Class Teacher, and every role with `guardians.profile.view`: the guardians of their class teacher sections' students (decision 103) |
| `guardians.profile.create` | school | Guardians (C) | Principal, School Admin: add a guardian and link them to a student (decision 94) |
| `guardians.profile.edit` | school | Guardians (E) | Principal, Vice Principal, School Admin: a guardian's details (a new mobile needs a reason), how they are linked (decision 94), and pickup persons (decision 95) |
| `guardians.link.end` | school | Guardians (D) | School Admin: unlink a guardian from a student, for a reason; the link is kept (decision 94) |
| `custom_fields.field.view` | school | School profile, branding, settings | Principal, Vice Principal, School Admin (decision 64) |
| `custom_fields.field.manage` | school | School profile, branding, settings | Principal, School Admin (decision 64) |
| `messaging.template.view` | school | Message templates and credits | Principal, Vice Principal, School Admin |
| `messaging.template.edit` | school | Message templates and credits | Principal, School Admin |
| `messaging.log.view` | school | Message templates and credits | Principal, Vice Principal, School Admin |
| `messaging.wallet.view` | school | Message templates and credits | Principal, Vice Principal, School Admin |
| `platform.organization.view` | platform | Organizations and schools | Super Admin, Platform Support, Platform Finance (decision 72) |
| `platform.organization.manage` (sensitive) | platform | Organizations and schools | Super Admin (decision 72) |
| `platform.plan.view` | platform | Plans, features, limits | Super Admin, Platform Support, Platform Finance (decision 73) |
| `platform.plan.manage` | platform | Plans, features, limits | Super Admin (decision 73) |
| `platform.subscription.view` | platform | Subscriptions | Super Admin, Platform Support, Platform Finance (decision 73) |
| `platform.subscription.manage` (sensitive) | platform | Subscriptions | Super Admin, Platform Finance; includes feature overrides (decision 73) |
| `billing.subscription.view` | organization | Subscription and invoices | Chairman, Group Admin (decision 73) |

Notes:
- Series, workflows, message templates and document types are declared by modules in code, so a school can only view and edit them; the matrix's C and D on that row have no key. A series is never deleted.
- Seeing and issuing a document uses each document type's own permissions, from its module. Filling custom fields in a record uses that entity's own edit permission and, for sensitive fields, its sensitive permission.
- Credit top-ups are a platform console command until the console's billing part (decision 65), so the school has no wallet key beyond view.
- The approvals inbox and the notification bell need no permission: a person sees only their own items.
- Every other role template exists (all 30 default roles) but grants nothing yet, apart from `school.structure.view` for the Class Teacher and Subject Teacher, and `students.profile.view` for the Accountant and Counselor. Each module adds its cells from this document when it is built (decision 45).
