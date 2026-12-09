# Vidyamesh – Delivery Plan and Implementation Phases

This is the tracking document. `docs/SPEC.md` says *what* to build; this file says *in what order*, in what size pieces, and how we know each piece is finished. Tick a box only when its exit criteria are met. `docs/PROGRESS.md` holds the current status in a few lines.

## How to read this plan

- **Phase** – a block of work that ends with a review by the product owner.
- **Milestone** – a slice inside a phase that ends in something that can be demonstrated.
- **Exit criteria** – what must be true before the phase is called done. Every module also meets the Definition of Done in SPEC Section 14.
- **Size** – a rough estimate in developer-weeks for one experienced developer working with AI assistance. These are planning guesses, not commitments; Phase 0 deliverable 18 refines them.

## Branching and tracking rules

- `main` always holds reviewed work. Each phase or module is built on its own branch (`phase-0/architecture`, `phase-1a/tenancy`, `feat/fees-ledger`) and merged after review.
- Conventional commits (`feat:`, `fix:`, `docs:`, `test:`, `chore:`).
- A tag marks the end of every phase: `phase-0-approved`, `phase-1a-approved`, and so on.
- Every decision that changes the spec goes into `docs/DECISIONS.md` in the same commit.

## Timeline at a glance

| Order | Phase | Size (dev-weeks) | Ends with |
|---|---|---|---|
| 1 | 0. Architecture | 2 | Approved blueprint |
| 2 | 1a. Foundation | 4 | Login to an empty, isolated workspace |
| 3 | 1b. Platform | 5 | A school can sign up, be approved, and be configured |
| 4 | 2. School Setup & People | 5 | A school's Excel data is imported |
| 5 | 4a. Fee Collection | 6 | Fees collected with correct books |
| 6 | 3a. Daily Operations core | 5 | **First school live** |
| 7 | 3b. Daily Operations rest | 4 | Daily use by teachers and parents |
| 8 | 4b. Accounting | 5 | Auditor-ready books |
| 9 | 5. Examinations | 6 | First report cards |
| 10 | Pilot review | — | Reordered backlog |
| 11 | 6. Admissions CRM & Website | 5 | Online admissions |
| 12 | 7. Operations | 9 | Transport, library, hostel, front office |
| 13 | 8. HR & Payroll | 6 | Payroll run |
| 14 | 9. Advanced | open | Differentiators |

**Path to the first live school: about 27 developer-weeks** (Phases 0 to 3a).

The team is the product owner and Claude (AI), so there is one work stream. The sizes above were estimated for a full-time developer working with AI; with this team the real pace depends on how many working sessions happen each week and how quickly each phase is reviewed, and it has not been measured yet. The plan is therefore driven by scope and order, not by a fixed date:

- Phase 1a is the first real measure of pace. After it, the sizes in this table are re-estimated from what it actually took.
- No pilot school is committed yet, so no session start date is binding. A school can also start mid-session with fee collection and attendance if it imports opening balances.
- If a June 2027 start becomes a commitment, the scope to cut first is in Phase 3a (period-wise attendance, voice channel, iOS app), never fee correctness or tenant isolation.

---

## Phase 0 – Architecture (no feature code)

Delivered in three review batches, because the later documents depend on decisions made in the earlier ones.

### Batch 0A – Foundations
- [x] 1. Requirement analysis → `architecture/01-requirement-analysis.md`
- [x] 2. System architecture → `architecture/02-system-architecture.md`
- [x] 3. Multi-tenant strategy → `architecture/03-multi-tenancy.md`
- [x] 6. Folder structure → `architecture/06-folder-structure.md`
- [x] 7. Authentication flows → `architecture/07-auth-flows.md`
- [x] 13. Hosting plan → `architecture/13-hosting-plan.md`
- [ ] **Review 0A** by the product owner

### Batch 0B – Data and permissions
- [x] 4. ERD (detailed for Phases 1–3a, outline for the rest) → `architecture/04-erd.md`
- [x] 5. Module dependency diagram → `architecture/05-module-dependencies.md`
- [x] 8. Role and permission matrix → `architecture/08-permission-matrix.md`
- [x] 10. Fee ledger and accounting design with worked examples → `architecture/10-fee-ledger-and-accounting.md`
- [x] 11. Platform engines design → `architecture/11-platform-engines.md`
- [x] 14. Capacity and data-volume model → `architecture/14-capacity-model.md`
- [ ] **Review 0B** by the product owner
- [ ] Accountant review of document 10, Sections 5 to 8 and 12

### Batch 0C – Workflows, integrations, and plan
- [x] 9. Key workflow diagrams → `architecture/09-key-workflows.md`
- [x] 12. Integration plan (adapters) → `architecture/12-integration-plan.md`
- [x] 15. Compliance register → `architecture/15-compliance-register.md`
- [x] 16. School onboarding checklist → `architecture/16-school-onboarding-checklist.md`
- [x] 17. Threat model → `architecture/17-threat-model.md`
- [x] 18. Detailed roadmap with sizes and risks → `architecture/18-detailed-roadmap.md`
- [x] 19. Open decisions list → `architecture/19-open-decisions.md`
- [x] **Review of Phase 0 by the product owner → merge to `main`, tag `phase-0-approved`**

**Exit criteria:** all 19 documents reviewed; open questions in document 1 answered or given a default; no feature code written.

---

## Phase 1a – Foundation

**Goal:** a user can log in to an empty workspace that is provably isolated from every other tenant, on a deployed server.

### M1 – Repository and delivery pipeline
- [x] One Laravel project with the Vue app in `resources/js`, plus `infra/` (decision 30)
- [x] Docker Compose for local development (PostgreSQL, Redis, Gotenberg, Mailpit). _SeaweedFS was added as the local S3-compatible store in Phase 1b M1 (decision 58); MinIO no longer publishes Docker images._
- [x] CI: Pint, Larastan, Pest, frontend lint, build, bundle-size budget, dependency audit _(workflow written; every check passes locally; it has not run on GitHub yet because there is no remote repository)_
- [ ] Lite server provisioned; deploy on merge to `main`; backup and a first restore drill _(deferred: hosting is chosen after the system runs locally, decision 28; does not block M2–M5)_
- [x] Sentry and health check endpoint _(Sentry is installed and stays off until a DSN is set)_

### M2 – Tenancy core
- [x] `organizations`, `schools`, `domains`, `access_scopes` tables
- [x] Tenant context, host resolution, database session settings
- [x] `tenantTable()` migration helper that adds columns, indexes, and RLS policies
- [x] Database roles (`owner`, `app`, `platform`)
- [x] Job, scheduler, and cache tenant handling
- [x] Storage and broadcast tenant handling _(built in Phase 1b: file paths come from the tenant context and only `FileStorage` reaches the bucket (decision 60); live-update channels are named by school and user and authorised against the context (decision 68))_
- [x] Isolation test suite and architecture tests (run in CI) _(`X-School` header tests added in M3; per-model API tests arrive with the first module)_

### M3 – Identity and login
- [x] Global `users`, memberships, devices and sessions
- [x] Staff password login, lockout, password reset
- [x] OTP login with rate limits (fake SMS driver) _(SMS written to the log; decision 40)_
- [x] TOTP 2FA with recovery codes _(required for platform scope; schools can require it per role since M4)_
- [x] School/role switcher and cross-domain handoff
- [x] Mobile token login _(API with `X-School`; the app itself is Phase 3)_

### M4 – Roles and permissions
- [x] Permission registry and seeding from the matrix _(all 30 default roles; each module adds its matrix cells when built, decision 45)_
- [x] Role templates copied to each new school; custom roles
- [x] Permission resolver across platform, organization, and school scopes
- [x] Policy base classes; `v-can` directive and route guards

### M5 – App shell and component library
- [x] SCSS theme from the brand tokens; fonts with Indic fallbacks _(Inter, Noto Sans Tamil and Noto Sans Devanagari, self-hosted; decision 49)_
- [x] Shell: sidebar, top bar, switchers, breadcrumbs, notification center placeholder behind a flag _(search, notifications, approvals and the year switcher are flags in `config/features.php`, all off, so nothing is shown yet; decision 52)_
- [x] DataTable, forms, modal, drawer, stat card, chart wrapper, uploader, date picker, INR input, state components, confirm dialog _(gallery at `/dev/components`, local only)_
- [x] i18n setup (English, Hindi), API client with interceptors _(Tamil too; all three have the same keys, checked in CI; Tamil and Hindi still need a native reader's review)_
- [x] Playwright set up with the login journey _(10 journeys: password, OTP, 2FA with recovery code, switcher and handoff, roles, phone drawer, Tamil; decision 53)_

**Exit criteria:** two seeded organizations cannot see each other in any test; login, 2FA, switcher, and handoff pass end to end locally (and on the deployed server once hosting is chosen); component library documented on an internal page.
_Met locally on 2026-12-05: isolation suite 71 passed; Playwright 10 passed (three runs in a row). Switching role on the same address is covered by the PHP tests, since no demo person has two memberships on one address. The deployed-server part waits for hosting (decision 28)._

---

## Phase 1b – Platform

**Goal:** a school can sign up, be approved by Super Admin, and finish the setup wizard.

### M1 – Platform engines (part 1)
- [x] Audit log _(decision 57)_
- [x] File storage service (private bucket, signed URLs, virus-scan hook) _(SeaweedFS locally, ClamAV on servers; tenant paths, so the storage half of Phase 1a M2's moved item is done; decisions 58–60)_
- [x] Number sequences _(API now, screen with the first module that declares a series; decisions 55, 56)_
- [x] Approval workflow engine and "My Approvals" inbox _(engine, API and screen built and tested; decision 63. The `approvals` flag is on since the first workflow, student corrections, decision 98)_
- [x] Custom fields _(engine, API, settings screen and form component built and tested; the `custom_fields` flag stays off until the first module registers an entity; decision 64)_

### M2 – Messaging and documents
- [x] Messaging pipeline with channel adapters (in-app, email, fake SMS/WhatsApp/voice), templates, credit wallet metering _(decisions 65, 66; push in the next item)_
- [x] Push notifications (FCM) and Reverb real-time channel _(decisions 67, 68; fake push driver until a Firebase project exists)_
- [x] Document template engine with Gotenberg, QR verification page _(the editor screen was behind the `documents` flag until the first module issued a document, the TC, decision 107; Tamil amounts in words wait for a native reader)_

### M3 – Super Admin
- [x] Platform console (`admin` host), 2FA enforced
- [x] Organizations, schools, domains (including custom domain verification) _(DNS is checked when staff press **Check now**, and hourly for new domains by `domains:check`, decision 74)_
- [x] Plans, feature flags, usage limits (sample plans), subscriptions, trial and suspension _(decision 73; limits built for schools and storage, flags for custom domains, WhatsApp and voice; each later module adds its own. Proration and renewal invoices belong to SaaS billing, which is not yet in any phase)_
- [x] Sign-up → verification → approval flow _(decision 74; acceptance of the terms and DPA waits for their texts)_
- [x] Implementation tracker (go-live checklist) _(decision 75; the automatic go-live checks come with the modules they read)_
- [x] Impersonation with reason, banner, time limit _(decision 76; web only)_
- [x] Platform dashboard with live numbers _(decision 77; message counts are summarised nightly; total students and SaaS revenue wait for their data)_

### M4 – School setup
- [x] Setup wizard: profile, branding, legal entities and bank accounts, board, academic year _(decision 78; profile, board and branding built in part A; legal entities and bank accounts in part B, decision 79; academic years in part C, decision 81; the wizard in part D, decision 82, which marks C1 and C2 done and C3 in progress. Its number series step joins with the first module that defines a series)_
- [x] ~~School settings pages~~ _(dropped by decision 83: every setting has its page already)_
- [x] Import and export framework (engine only; first importers arrive in Phase 2) _(decision 84, part F: template, mapping remembered per school, dry run, error file, control totals, live run on the `imports` queue, rollback; Excel and CSV exports up to 1,000 rows with `data.export.personal`. The import screens come with the first importer; queued and PDF exports with `batch_runs`)_

### M5 – Module switches _(decision 80, confirmed 05/12/2026. Built before M4 part C, so everything school setup still adds is declared the new way)_
- [x] Module manifests and registry (core or optional, requires, works with); each optional module is a plan flag _(part A)_
- [x] The school's own choice (`school_feature_periods`; everything optional starts off) and **Settings → Modules** _(parts A and E; the `modules` switch is on since the first part a school switches, the full Aadhaar number, decision 96)_
- [x] Enforcement by ownership: permissions, routes _(part A)_, engine definitions _(part B)_, scheduled work, queued jobs, listeners, contracts between modules _(part C)_
- [x] Switching on and off: requirements offered together, blocks and warnings, frozen data _(part D, with the API)_
- [x] Architecture tests, the switch-off suite over every optional module, and a browser journey _(tests and suite done in parts C and E; the browser journey switches the full Aadhaar number on and off (decision 96). An optional module's own journey, with its menu item and address closing, comes with the first optional module)_

**Exit criteria:** the demo script shows sign-up to a configured, branded workspace; an impersonation session appears in the audit log; a templated PDF with Hindi text prints correctly.

---

## Phase 2 – School Setup & People

**Goal:** a school moves its data in from Excel.

### M1 – Academic structure _(decision 85: parts A to E)_
- [x] Academic years and terms; classes, sections (shift, medium), streams, houses, batches, rooms _(academic years and terms built in Phase 1b, decision 81; classes, streams, shifts, houses and rooms in part A, sections in part B (decision 86), batches in part D (decision 88); who is in each batch with enrollments, M2 part B (decision 92))_
- [x] Subjects, class-subject mapping, language and elective groups _(decision 87, part C; each student's own choice with enrollments, M2 part B, decision 92)_
- [x] School calendar: holidays and working days _(decision 89, part E: weekly offs, holidays, extra working days, events and sudden closures for the school or some classes, and the working days of the year and each term; telling parents of a closure waits for an SMS or WhatsApp provider, decision 96)_
- _Addition (decision 91, asked for 06/12/2026): one-step presets beside "Add the usual classes": the usual streams, houses and subjects, a numbered run of rooms, and the holidays of the same date every year._
- _Addition (decision 93, asked for 06/12/2026): a ready-made CBSE plan of every class's subjects, for a school with no earlier year to copy from._

### M2 – Students and guardians _(decision 90: parts A to E)_
- [x] Student profile with custom fields, documents, medical (encrypted) _(part A: the profile, photo and custom fields; part D1, decision 95: documents, and medical details encrypted with each showing logged; part D2, decision 96: the full Aadhaar number where the school switches it on)_
- [x] Enrollment per academic year; admission number; per-student subject selection _(part A: admission into a section of a year, the admission number series and Settings → Number series; part B (decision 92): roll numbers, houses, each student's subject choices, batch members, moving section and the history, on Class lists and the student's page)_
- [x] Guardians, siblings, family view, authorized pickup _(part C, decision 94: guardians for the whole organization, their links to students, matching by mobile number, brothers and sisters, the family view; part D1, decision 95: authorized pickup persons with photos)_
- [x] Search and filters; bulk update _(decision 97: part E1, the list's filters, its export and the basic view; part E2 (decision 98), bulk update and corrections through approval; part E3 (decision 99), search across the school with Ctrl+K)_

### M3 – Staff
- [x] Staff master, departments, designations, documents _(decision 100, part A: the staff record, departments and designations; decision 101, part B: qualifications, training hours, documents with expiry, police verification, PAN and bank account)_
- [x] Class teacher and subject-section allocation _(decision 102, part C: class teachers, subject teachers by section, batch teachers, history, copy from another year, workload. Teachers' own view of their students comes with logins, part D)_
- [x] Staff logins and role assignment _(decision 103, part D: a sign-in from the staff record with roles, the invitation, ended with a reason or when relieved; teachers' own record; class and subject teachers see the students they teach, class teachers their guardians)_

### M4 – Import wizard
- [x] Importers: students with guardians, staff, opening fee balances _(decision 104, part A: students with guardians; decision 105, part B: staff. Opening fee balances are moved to Phase 4a M3: they are fee charges, written only through the charge posting API, rule 8)_
- [x] Validation preview, error file, dry run, batch rollback _(engine, decision 84; screens, decision 104: Import data, matching columns, the dry run's rows to fix and error file, the run and taking it back; rolled-back students are cancelled, never deleted)_

### M5 – Year cycle basics
- [x] Section transfer, withdrawal, strike-off, re-admission _(section transfer, decision 92; decision 106, part A: withdrawal and strike-off on a date for a reason, the enrollment closed, re-admission, and the history)_
- [x] Transfer Certificate with serial numbers and cancellation _(decision 107, part B: asked for by the office, approved by the Principal, numbered and printed in English, Tamil or Hindi, cancelled with approval, the TC register; clearance checks come with Fees and Library)_
- [x] Manual bulk promotion and year-end rollover wizard _(decision 108, part C: Year-end promotion, a section at a time, with the usual decision proposed and the exceptions changed; this year's enrollments marked and linked, never changed; taken back as a whole until the next year's records are used; the last class passes out)_
- [x] Admission and Withdrawal Register print _(decision 109, part D: Students → Registers prints the Admission and Withdrawal Register and the TC register for a period, in English, Tamil or Hindi, from the school's templates; later changes as dated amendments; each printing audited)_

**Exit criteria:** a 600-student Excel file imports with errors reported row by row and can be rolled back; a TC prints in English and Hindi; rollover creates next year's enrollments without touching history.

---

## Phase 4a – Fee Collection

**Goal:** a school collects fees at the counter and online, and the books are correct from the first receipt.

### M1 – Accounting core
- [x] Chart of accounts template; fiscal years and periods _(decision 110, part A: the core module Books; each entity's chart from the template with its bank accounts, April-to-March years of twelve months, a month locked when the Principal approves)_
- [x] Journal entries and lines with database-enforced balance and immutability _(decision 110, part A: balanced at commit, never changed or added to, numbered per year, kept out of locked months; the posting service `Journal`)_
- [x] Accounting posting service and posting rules (both accrual and cash) _(the service, decision 110; the rules, part B, decision 115: built as document 10 writes them at the product owner's choice, ahead of the chartered accountant's review, whose changes come in a later decision before go-live; worked examples 1 to 3 run as tests on both bases)_

### M2 – Fee setup
- [x] Fee heads (entity, bank account, income account, GST flag), groups, structures, installments _(decision 111, part A: fee groups and heads; decision 112, part B: structures per year and students, installments, approved by the Principal and then final, revisions and copies)_
- [x] Student fee assignment, pro-rata, optional fees _(decision 113, part C: each student's plans follow the approved structures and their year, forward only; part-year heads pro-rata by month from joining; optional heads taken and left by date; demands are raised from the plans in M3)_
- [x] Concessions with approval; late fee rules _(decision 114, part D: kinds of concession; a concession per student, approved at once below ₹5,000 of the year or by the Principal, fixed before percentage, never below zero, ended rather than changed; late fee rules flat, per day or slab with grace days and a cap, one a fee head a year. Charging late fees and adjustments against demands come with M3)_

### M3 – Student ledger
- [x] Demand generation; charge posting API _(decision 116, part A: demands raised from the fee plans, concessions as adjustments, cancelled or reversed when the plans change while unpaid, put in the books on their accrual date by a nightly run; decision 117, part B: the charge posting API, charges by hand, late fees charged, waivers and write-offs with approval)_
- [x] Importer of opening fee balances _(moved from Phase 2 M4, decision 104; decision 119, part D: the `fee_opening_balances` importer raises dues of the current year through the demands service the charge posting API uses, kept out of the books, which hold them as opening balances)_
- [x] Payment allocation (configurable order), advance balance, arrears, deposits _(decision 118, part C: payments with allocation in the school's order or as chosen, family payments, the advance balance applied as dues fall due, deposits held, in the books on both bases; decision 119, part D: arrears stay in their year, shown on the student's page and the section list, and payments settle them in the school's order)_

### M4 – Counter collection
- [x] Cashier screen (search, family payment, part payment, multiple modes) _(decision 120, part A)_
- [x] Receipts per series, PDF and share; cancellation with approval _(decisions 120 and 121, parts A and B)_
- [x] Cheque register and bounce; day-end closing _(cheque register, deposit, clearing and bounce with a charge built, decision 122, part C; day-end closing by denomination, cash deposits and the cash and receipt-number controls, decision 123, part D)_

### M5 – Online collection
- [ ] Gateway abstraction with Razorpay; per-school merchant keys (encrypted) _(decision 124, part A: each legal entity's own Razorpay account, keys checked and kept encrypted, a test gateway outside production; orders and payments come with part B, so this stays unticked until then)_
- [ ] Parent Pay Now, pay-by-link without login _(decision 124: pay-by-link in part B; the Pay Now button needs parents to sign in, which comes with the parent portal, Phase 3a M3, and reuses the same payment)_
- [ ] Webhooks (signed, idempotent), pending re-check job, settlement reconciliation

### M6 – Follow-up and reports
- [ ] Reminders schedule; defaulters list
- [ ] Refunds through approval
- [ ] Collection, outstanding, concession, head-wise, class-wise reports; trial balance to prove the books

**Exit criteria:** worked examples from the ledger design pass as automated tests; duplicate webhook and double-submit tests pass; the trial balance balances after the full seed and after every test; a peak-load test of a fee due date is recorded.

---

## Phase 3a – Daily Operations core → first school live

**Goal:** teachers mark attendance, parents get alerts and circulars, and both use the app.

### M1 – Attendance
- [ ] Daily and period-wise modes; mobile marking with offline queue and idempotency
- [ ] Absent alerts at cut-off; holiday and closure handling
- [ ] Lock, edit by approval, leave requests from parents
- [ ] Daily summary, monthly register, defaulters

### M2 – Communication
- [ ] Real SMS (DLT), WhatsApp, and voice adapters for the chosen provider
- [ ] Circulars and announcements with targeting, read receipts, acknowledgement
- [ ] Emergency broadcast; delivery reports; credit ledger

### M3 – Portals and apps
- [ ] Parent portal: children, attendance, fees and pay, circulars, leave
- [ ] Teacher portal: today, attendance, messages
- [ ] PWA (offline shell, push) and Capacitor builds published to the Play Store and App Store
- [ ] Recycled-number re-verification

### M4 – Go-live readiness
- [ ] Basic staff leave
- [ ] Principal and accountant dashboards
- [ ] Peak-load test of morning attendance; restore drill; pilot school onboarding checklist complete

**Exit criteria:** one pilot school runs attendance, alerts, and fee collection for two weeks with no data-loss or isolation incident.

---

## Phase 3b – Daily Operations rest
- [ ] Homework and assignments with submissions and evaluation
- [ ] School diary / daily class log
- [ ] Manual timetable builder; substitution with suggestions
- [ ] Student portal
- [ ] ID cards (templates, bulk print); bonafide, character, study, fee, and 80C certificates
- [ ] Parent service requests
- [ ] Parent–teacher messaging; PTM booking

**Exit criteria:** a teacher's full day (timetable → attendance → class log → homework) runs on a phone.

## Phase 4b – Accounting
- [ ] Manual vouchers (receipt, payment, journal, contra) with maker-checker
- [ ] Day book, cash book, bank book, ledger, trial balance
- [ ] Income and Expenditure, Receipts and Payments, balance sheet; campus and fund views
- [ ] Period lock, year-end closing, opening balances
- [ ] Bank reconciliation with statement import
- [ ] Budgets, petty cash, vendor payments with TDS and GST ledgers
- [ ] Tally export

**Exit criteria:** a chartered accountant reviews the statements from seed data and signs off on the formats.

## Phase 5 – Examinations
- [ ] Grading schemes and assessment structure per board and class
- [ ] Exam schedule, hall tickets, seating, invigilation
- [ ] Mark entry grid and import, verification, moderation, lock and publish
- [ ] Result rules; co-scholastic; HPC; remarks bank
- [ ] Report card templates and bulk PDF; tabulation register
- [ ] Re-exam and compartment; result withheld
- [ ] Rule-based promotion
- [ ] Performance analytics

**Exit criteria:** a CBSE and a State-board sample class each produce correct report cards for 40 students in under five minutes on the Lite server.

## Pilot review
- [ ] Two or three schools complete a term
- [ ] Feedback triaged; Phases 6–9 reordered and re-estimated

## Phase 6 – Admissions CRM & Website
- [ ] Enquiries, pipeline, follow-ups, counselor assignment
- [ ] Public admission form with payment and status tracking
- [ ] Entrance tests, merit list, waitlist, seat matrix
- [ ] One-click conversion to student
- [ ] Website CMS and mandatory public disclosure page

## Phase 7 – Operations
- [ ] Transport (vehicles, routes, stop fees, conductor app)
- [ ] Library
- [ ] Inventory, purchase, assets (with postings)
- [ ] Hostel
- [ ] Front office, visitors, gate pass, infirmary, incident log
- [ ] Pre-primary daily reports and daycare
- [ ] Compliance and affiliation tracker

## Phase 8 – HR & Payroll
- [ ] Staff attendance (app, biometric adapter, manual)
- [ ] Leave policies; recruitment; exit
- [ ] Salary structures, payroll run, LOP, statutory deductions (with postings)
- [ ] Payslips, bank file, Form 16 data
- [ ] Appraisals

## Phase 9 – Advanced
- [ ] Timetable auto-generation
- [ ] Custom report builder and scheduled reports
- [ ] White-label app pipeline; partner portal
- [ ] GPS and biometric adapters; DigiLocker
- [ ] Canteen wallet; donations with 80G
- [ ] AI-assisted features
- [ ] Public API and webhooks

## Candidates, not yet planned
Features from a school services proposal reviewed on 08/12/2026 that the spec does not have. Each is planned in detail, with a decision, before it is given a phase (document 19, items 37 to 40). The rest of that proposal's portal modules are already in the phases above; its agency services (social media, campaigns, video shoots, IT setup, training) are not software.
- [ ] Recorded classes and doubt corner (after Phase 3a M3; needs a video service, approved first)
- [ ] AI doubt assistant (after recorded classes; spec Section V rules)
- [ ] Online exams and quizzes with automatic marking (with Phase 5)
- [ ] Digital yearbook or newsletter (after Phase 6)
