# 08 – Role and Permission Matrix

Phase 0 deliverable 8. What each default role may do. Schools can edit these roles and create their own; this matrix is what a new school starts with, and it is the source for the permission seeder.

## 1. How permissions work

- A permission is named `module.resource.action`, for example `fees.receipt.cancel`.
- Standard actions: **V** view, **C** create, **E** edit, **D** delete (soft delete or cancel; never a hard delete of financial or academic records), **A** approve, **X** export.
- A role is a set of permissions. A user's effective permissions are the union of their roles along the scope chain (document 03, Section 8).
- **A permission says what kind of thing a user may do. A Policy then decides which records.** The scope rules in Section 2 are enforced in Policies and cannot be switched off by editing a role.
- Each module declares its permissions in `permissions.php`; a test fails if a route has no permission or a permission is not in this matrix.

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

These are never included in a role by implication. Each is a separate permission, granted explicitly, and every use is written to the audit log.

| Permission | Default holders |
|---|---|
| `students.medical.view` / `.edit` | Nurse, Principal; Class Teacher sees allergies and emergency contact only |
| `students.counselling.view` / `.edit` | Counselor only |
| `students.discipline.view` / `.edit` | Principal, Vice Principal, Academic Coordinator |
| `students.aadhaar.view_full` | School Admin |
| `staff.salary.view` | HR Manager, Accountant, Principal |
| `staff.bank.view` | HR Manager, Accountant |
| `safety.concern.view` | The designated child-protection officer only |
| `data.export.personal` | School Admin, Principal (every export logged with row count) |
| `fees.allocation.override` | Accountant |
| `access.role.manage` | School Admin, Principal |
| `access.impersonation.view` | School Admin, Principal |

## 4. Maker-checker

The person who requests cannot approve their own request, even if their role holds both permissions.

| Action | Maker | Checker (default) | Default threshold |
|---|---|---|---|
| Receipt cancellation | Cashier | Accountant | Always |
| Refund | Cashier, Accountant | Accountant ≤ ₹10,000; Principal above | Always |
| Concession | Accountant, School Admin | Principal | Above ₹5,000 or 25% of a head |
| Late fee waiver | Cashier | Accountant | Above ₹500 |
| Write-off | Accountant | Principal | Always |
| Manual accounting voucher | Accountant | Principal or second Accountant | Above ₹25,000 |
| Attendance edit after lock | Class Teacher | Academic Coordinator or Principal | Always |
| Name, date of birth, category correction | School Admin | Principal | Always |
| TC issue and TC cancellation | School Admin | Principal | Always |
| Marks change after publish | Exam Controller | Principal | Always |
| Payroll finalisation | HR Manager | Principal | Always |
| Purchase order | Store Manager | Accountant, then Principal above ₹50,000 | Always |

Thresholds are school settings.

## 5. School roles – leadership and academic

Cell format: actions, then scope. A dash means no access.

| Resource | Principal | Vice Principal | School Admin | Academic Coordinator | Class Teacher | Subject Teacher | Exam Controller |
|---|---|---|---|---|---|---|---|
| **Setup** | | | | | | | |
| School profile, branding, settings | VE | V | VCE | — | — | — | — |
| Academic years, terms, rollover | VCEA | V | VCE | V | — | — | V |
| Classes, sections, subjects, batches | VCED | VCE | VCED | VCE grp | V sec | V sub | V |
| Calendar and holidays | VCED | VCED | VCED | VCE | V | V | V |
| Roles and users | VCED | V | VCED | — | — | — | — |
| Number series, templates, workflows | VE | V | VCED | — | — | — | — |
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
| Message templates and credits | VE | V | VCED | — | — | — | — |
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
| Audit log | V | — | V | — | — | — | — |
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

Every staff role also has self-service: own profile, own attendance and leave, own payslips, own devices and sessions.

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
| Organization users and roles | V | VCED |
| Subscription and invoices | V | V; pay |
| Books of account across entities | VX | VX |
| Approvals | Final approver where a workflow names the organization | Own queue |
| Collect money, mark attendance, enter marks | — | — |

Organization roles are deliberately unable to do daily operational work in a school. To do so, the person is given a school role as well.

## 9. Platform roles

Used only on the admin host, with 2FA.

| Resource | Super Admin | Platform Support | Platform Finance | Channel Partner |
|---|---|---|---|---|
| Organizations and schools | VCEDA | V | V | V (own referrals) |
| Sign-up approval | A | V | — | C (refer) |
| Plans, features, limits | VCED | V | V | — |
| Subscriptions | VCED | V | VCE | V (own referrals) |
| SaaS invoices and payments | VCEX | — | VCEX | V commission |
| Credit wallets | VCE | V | VCE | — |
| Implementation tracker | VCE | VCE | V | V (own referrals) |
| Impersonation | C (reason, time limit) | C (reason, time limit) | — | — |
| Support tickets | VCE | VCE | V (billing) | C |
| Master data, platform settings | VCED | V | — | — |
| Platform audit log | V | — | — | — |
| School data without impersonation | — | — | — | — |

No platform role can read a school's data except through an impersonation session, which the school can see in its own log.

## 10. From matrix to code

1. Each cell becomes permission names in the module's `permissions.php`.
2. The seeder creates the role templates from this document's data file (`database/seeders/Platform/role_templates.php`), so the matrix and the seed cannot differ.
3. For every role, a generated Pest test logs in as that role and calls every endpoint, asserting allowed or 403 according to the matrix.
4. Changes to a default role in a later release are applied to schools only if the school has not edited that role; otherwise the school admin is shown the difference and chooses.

## 11. Changes during Phase 1a M4

- The role templates live in `app/Platform/Access/role_templates.php`, because new schools are provisioned at run time, not only by seeders.
- All 30 default roles exist now. They grant only permissions that are registered; today these are `access.role.view` and `access.role.manage`. Each module adds its cells from this document when it is built (decision 45).
- Section 10, point 4 is built: an unedited copy of a default role follows template changes; an edited copy is left alone. Showing the school admin the difference is not built yet.
- A person can grant only permissions they hold, and no change may leave a school or organization without a role manager (decision 46).
- Every use of a sensitive permission is to be written to the audit log; the audit log arrives in Phase 1b.

