# Vidyamesh – Complete School Management SaaS Platform (Master Specification v3)

> This is the single master specification. It merges Master Build Prompt v2 with the review addendum and the product owner's confirmed decisions (PostgreSQL, full double-entry accounting, fastest path to a live school). Keep `docs/PROGRESS.md` and `docs/DECISIONS.md` up to date. Work one phase at a time and stop for review between phases.
>
> Items marked *(legal review)* must be confirmed by a lawyer or chartered accountant before they are built. Do not treat them as settled facts.

---

## 0. Working Agreement (read first)

You are the lead architect and full-stack engineer on Vidyamesh. Follow these rules for the whole project:

1. **Work in phases.** Never build more than the current phase. At the end of each phase, stop, summarize what was built, list known gaps, and wait for approval.
2. **Start with Phase 0 (architecture only, no feature code).** Do not write feature code until the Phase 0 documents are approved.
3. **Nothing fake.** Every button, statistic, filter, and export must work end to end against the real database. If something cannot be built yet, hide it behind a feature flag. Do not show a dead control.
4. **Ask instead of guessing** when a business rule is unclear (for example, how a late fee is calculated). Record each answer in `docs/DECISIONS.md`.
5. **Keep the docs current.** `docs/PROGRESS.md` records what is done, in progress, and next. `docs/DECISIONS.md` records architecture decisions with their reasons.
6. **Meet the Definition of Done (Section 14) for every module** before calling it complete.
7. **Prove tenant isolation.** Every new school-scoped model needs an automated test showing that School A cannot read or write School B's data.
8. **Use realistic Indian sample data:** Indian names, addresses, phone formats, INR amounts, and CBSE- or State-board-style classes.
9. **Design depth follows the roadmap.** Phase 0 produces a *detailed* design (ERD, API, permissions) for the foundation and the fast-track scope in Section 13, and an *outline* design (entities and relationships, no column detail) for everything later. Each later phase starts with its own design step, reviewed before code is written.
10. **One vertical slice at a time.** Inside a phase, take one module to the full Definition of Done before starting the next.
11. **Prove it, do not claim it.** When reporting a module as done, paste the test run output and the list of Playwright journeys that passed. If a test is skipped or failing, say so.
12. **No silent scope changes.** A new dependency or a deviation from this spec needs an entry in `docs/DECISIONS.md` first. Never edit a migration after it has been merged; add a new one.
13. **Keep a conventions file** (`CLAUDE.md` / `AGENTS.md`) at the repo root with naming rules, folder layout, the commands that run tests and linters, and the tenancy rules.
14. **Use the defaults in Section 16** when the product owner has not answered. Record them in `DECISIONS.md` as "default, unconfirmed" and continue. Stop only for decisions that are expensive to reverse: money rules, the data model of posted financial documents, and legal items.

---

## 1. Product Overview

Vidyamesh is a multi-tenant, all-in-one School ERP and SaaS platform for Indian educational institutions. It serves single small private schools as well as large trusts and societies that run many campuses.

It digitizes the full school lifecycle, from **enquiry → admission → enrollment → daily academics → assessment → promotion → transfer certificate → alumni**, together with finance, HR, operations, and communication.

It must work for:
- CBSE, ICSE/ISC, State Boards, Matriculation, IB, and Cambridge. Nothing is built for one board: grading, report card format, certificates, and registers are configuration and templates, with presets shipped for CBSE, State board, Matriculation, and ICSE first.
- Pre-primary (Nursery, LKG, UKG) and daycare through Class 12, including streams (Science, Commerce, Humanities) and electives
- Junior / PU colleges (Classes 11–12 run as a separate institution in Karnataka, Andhra Pradesh, Telangana, Maharashtra) and coaching or foundation programmes that run inside a school
- English medium and regional-language medium schools, including schools that run both
- Parents who mainly use phones, often with low bandwidth, who prefer WhatsApp and OTP login over email, and some of whom have no smartphone at all

### Benchmark
Study how established Indian school ERPs work (Fedena, Entab CampusCare, MyClassboard, Teachmint, Edunext, Skolaro). Match their core workflows. Do better on usability, the parent mobile experience, onboarding speed, and data security.

Common patterns in these products (verify the specifics before copying a workflow):
- **Fees are the core.** Buying decisions are driven by fee collection, defaulter follow-up, and receipts. Products use a demand-and-collection model with several receipt books and bank accounts.
- **A branded parent app** (the school's own name and icon) is a standard selling point.
- **The vendor does the migration.** An implementation team imports the school's Excel data and configures fees and report cards. Self-service onboarding is rare; this is where Vidyamesh can be faster.
- **Report cards are customised per school,** so a flexible template engine saves the most support time.
- **Pricing is per student per year,** with SMS and WhatsApp credits and the branded app sold as add-ons, often through resellers.
- **Weak points to beat:** dated interfaces, slow support, modules that do not share data (library fines not reaching fees), poor regional-language printing, and hard exits (schools cannot get their data out).

---

## 2. Tenancy Model & Hierarchy

```
Platform (Vidyamesh, Super Admin)
 └── Organization / Trust (TENANT: the billing and subscription unit)
      ├── Legal Entity (trust, society, transport company…) → Bank Accounts, Books of Account
      └── School / Campus (institution type, UDISE+ code, affiliation no., branding, settings)
           └── Academic Year (e.g. 2026-27; each school sets its own dates)
                └── Class (Nursery…12) → Section (A, B…; shift, medium) → Student Enrollment
                     └── Batches / groups that cut across sections
```

- **Tenant = Organization.** One organization can have one or more schools (campuses). A small school is an organization with a single school.
- **Institution type** per school: school, pre-school/daycare, junior/PU college, coaching programme.
- **Shift** (morning, afternoon) and **medium of instruction** are attributes of a section. Timetable, attendance cut-off times, and staff allocation respect the shift.
- **Batches / groups** cut across sections: language groups, elective groups, activity clubs, remedial and foundation (JEE/NEET) batches. Attendance, timetable, homework, and fees can target a batch.
- **Legal entities and bank accounts.** One campus often collects money for more than one legal entity. Each fee head maps to a legal entity and bank account; receipt series, gateway merchant accounts, books of account, and reports follow that mapping.
- **Organization-level users** (Chairman, Trustee, Group Admin) see consolidated dashboards and can also run organization-level operations: inter-campus student transfer (history kept, no re-admission), staff transfer, shared masters, fee policy templates pushed down to campuses, and sibling/family links across campuses.

### Isolation strategy
A single PostgreSQL database with a shared schema. Every tenant-owned table has `organization_id`, and school-scoped tables also have `school_id`. Isolation is enforced by all of the following:

- a `BelongsToSchool` / `BelongsToOrganization` model trait with a global scope and auto-fill on create
- **PostgreSQL row-level security policies** on every tenant-owned table, keyed on session settings (`app.organization_id`, `app.school_id`) that the tenant middleware and the job middleware set on the database session at the start of each request and job, and reset at the end (see `architecture/03-multi-tenancy.md`). The application connects as a role that cannot bypass RLS; migrations and platform-level jobs use a separate privileged role. If PgBouncer is ever used it runs in session mode, so one tenant's settings can never leak into the next request. A query with no tenant setting must return zero rows.
- a tenant context resolved **only on the server**, from the subdomain or custom domain plus the authenticated user's membership. Never trust tenant or school IDs sent from the client.
- Policies that check the record's school against the active context
- composite indexes that start with `school_id`; every unique index on tenant data includes `school_id` or `organization_id`
- an architecture test (Pest arch) that fails the build on `withoutGlobalScopes`, `DB::table`, and raw queries outside an allow-listed set of classes
- automated cross-tenant tests in CI
- a documented path to a dedicated database per tenant for a future Enterprise plan. Do not build this now.

### Tenant context outside HTTP
Queued jobs, scheduled commands, broadcast channels, cache keys, storage paths, search indexes, and notification payloads must all carry and restore the organization and school context. A job with no tenant context must fail loudly, not run unscoped.

### Roles above the school
`spatie/laravel-permission` teams hold one team ID. Phase 0 must decide and document how organization-level roles and platform roles are stored and checked when the team is the school, and test it. _(Changed by decisions 43 and 44: own roles tables and resolver, not spatie; roles are held through memberships.)_

### URLs and domains
- `{school-slug}.vidyamesh.in`, with optional custom domains such as `erp.dpsxyz.edu.in`.
- Sanctum SPA cookies work across `*.vidyamesh.in`, but a custom domain is a different site. Phase 0 must design per-tenant stateful-domain and CORS resolution, wildcard TLS, and automatic certificate issue for custom domains. _(Changed by decision 12: the web app and API share each school's host and session cookies are host-only; moving between schools uses a one-time handoff. Custom domains are verified as in decision 72.)_

### IDs
`BIGINT` primary keys for joins, plus a ULID column for anything exposed in URLs or the API.

### Platform tables
Plans, features, and platform settings have no tenant ID and are accessible only to Super Admin.

---

## 3. Technology Stack and Hosting

### 3.1 Frontend
- Vue 3.5+ with the **Options API** (the project standard), built with Vite
- JavaScript with JSDoc types
- Bootstrap 5 with a custom SCSS theme (brand tokens). No other UI framework.
- Vue Router with route `meta` for permissions and breadcrumbs
- Pinia (options-style stores) for shared state only
- Axios through a single API client module with interceptors for auth, tenant context, errors, and retry. Components never call Axios directly.
- vue3-toastify, ApexCharts, vue-i18n
- `vite-plugin-pwa` (Workbox) for the PWA: installable, offline shell, push
- **Capacitor** wrapping the same Vue build for the Android and iOS apps (see 3.5)

### 3.2 Backend
- The current stable Laravel release at project start, on PHP 8.3+
- REST API under `/api/v1`, with API Resources for responses and Form Requests for validation
- Sanctum: SPA cookie auth for the web, personal access tokens for the mobile apps
- `spatie/laravel-permission` with the **teams** feature (team = school) _(Changed by decision 43: own roles tables.)_
- Queues on Redis with Horizon; the Scheduler for recurring jobs
- Laravel Reverb (WebSockets) for real-time notifications; the UI falls back to polling if the socket is down
- Audit logging with `spatie/laravel-activitylog` or an equivalent _(Changed by decision 57: our own `audit_logs` table, partitioned by month.)_
- Excel import and export with `maatwebsite/excel` (use a streaming writer for very large exports)
- PDF generation through **Gotenberg** (headless Chromium as its own service, with Indic fonts embedded in the image). **Not dompdf**, because it cannot shape Indic scripts correctly.
- `brick/money` for money arithmetic
- OpenAPI documentation generated from the code
- Pest for tests, Larastan for static analysis, Pint for formatting, Playwright for end-to-end tests

### 3.3 Data
- **PostgreSQL 16+** with row-level security; `pg_trgm` and full-text search for names
- Redis for cache, queues, sessions, and rate limits
- S3-compatible object storage with private buckets and signed URLs. Files are never public by default and never stored on the server's disk. _(Decision 58: SeaweedFS locally and in tests, since MinIO no longer publishes Docker images.)_
- Data stays in an **Indian region**.

### 3.4 Hosting profiles
The code is the same on every profile; infrastructure is chosen by environment variables. Every heavy component sits behind a Laravel driver or an adapter. **No feature may depend on a service that the Lite profile does not have.**

| Concern | Lite | Standard and above |
|---|---|---|
| Queue | Redis on the same server | Redis with Horizon on worker servers |
| Cache and sessions | Redis on the same server | Dedicated Redis |
| Real-time | Reverb on the same server | Reverb on its own server |
| PDF | One Gotenberg container, concurrency 1–2 | Gotenberg pool |
| Search | PostgreSQL full-text | Meilisearch or Typesense |
| Files | S3-compatible bucket | Same |
| Database | PostgreSQL on the same server | Managed PostgreSQL with a read replica |

**Profile 1 – Lite (pilot, roughly up to 10 schools or 5,000 students)**
- One VPS in India, 4 vCPU and 8 GB RAM, running Docker Compose: Caddy (automatic HTTPS, including on-demand certificates for custom domains), PHP-FPM, PostgreSQL, Redis, one Horizon worker container, Reverb, and Gotenberg.
- Cloudflare free plan in front for DNS, CDN, and basic WAF. The built Vue app is served as static files through it.
- Files and backups in an S3-compatible bucket in India.
- Backups: a nightly base backup plus continuous WAL archiving to the bucket (pgBackRest or WAL-G), giving point-in-time recovery. Restore drill monthly. On this profile recovery takes hours and there is no automatic failover.
- Email through Amazon SES (Mumbai). Errors through Sentry's free tier or self-hosted GlitchTip. A free uptime monitor. CI on the GitHub Actions free tier.
- Deploys with GitHub Actions over SSH, or a free self-hosted panel (Coolify or Dokploy).

**Profile 2 – Standard (roughly 10–100 schools)**
- Two or three servers: app and Reverb; workers and Gotenberg; the database on its own server or a managed PostgreSQL service. Add a load balancer with the second app server.

**Profile 3 – Scale**
- AWS Mumbai (ap-south-1): load-balanced containers, RDS PostgreSQL with replicas, ElastiCache, S3, autoscaled workers. Target RPO ≤ 15 min and RTO ≤ 4 h.

**Hosting platform (recommended, to confirm in Phase 0)** _(Changed by decision 28: the provider is chosen after the system runs locally.)_
- **First choice: DigitalOcean, Bangalore region.** A 4 vCPU / 8 GB server, object storage, managed PostgreSQL, and load balancers are all available in the same region, so the move from Lite to Standard needs no migration to another provider.
- **Alternative: AWS Lightsail, Mumbai,** if the plan is to end on full AWS. S3 and SES are in the same account and AWS India bills in INR.
- **Cheapest: an Indian VPS host.** Lower monthly cost and INR billing, but fewer managed services; check for object storage, snapshots, and support quality before choosing.
- Shared hosting (cPanel) and serverless PHP are not supported: the first cannot run workers, WebSockets, or Chromium, and the second costs more at this size.

### 3.5 Mobile
- Indian parents expect an app from the Play Store, and iOS limits PWAs (push only after "Add to Home Screen", no background sync). The Capacitor apps ship in the first go-live, from the same Vue code as the PWA.
- Budget: the parent app's first screen under 200 KB of JavaScript (gzipped), usable on a 2 GB RAM Android phone on a 3G-speed connection. CI checks the budget.
- Phase 0 plans the white-label build pipeline (per-school name, icon, and store listing), even if it is built later.

### 3.6 Other infrastructure
- Docker for local development; CI/CD with GitHub Actions
- Structured logs, slow query logs, Horizon monitoring, a health check endpoint
- Timestamps stored in UTC and shown in IST. Attendance dates, due dates, and holidays are date-only values in the school's time zone.

---

## 4. Identity, Authentication & Roles

### 4.1 Identity model
- There is **one global `users` table**. A person may hold several roles: a teacher who is also a parent, or a parent with children in two schools.
- A `school_user` / memberships table links a user to schools and roles. Users with more than one membership get a **school/role switcher**.
- Login identifier: **mobile number or email**. Parents log in by **mobile OTP** by default; staff log in with a password plus optional OTP.
- 2FA (TOTP) is mandatory for Super Admin and recommended for School Admin and Accountant.
- Super Admin can **impersonate** a school user for support. Impersonation needs a stated reason, is audit-logged, is shown on screen with a banner, and has a time limit.
- Self-service password reset, device and session list, forced logout, and lockout after failed attempts

### 4.2 Names and phone numbers in India
- **Names.** Do not force first name and last name. Store one full-name field plus optional parts, allow initials ("K. Ramesh"), and store the **name in the regional script** too, because TCs and certificates are often printed in the state language.
- **Shared numbers.** One mobile number is often shared by both parents, or by a parent and an older student. One login may link to several guardian and student records.
- **Changed numbers.** Changing a guardian's number is a school-side action with verification and an audit entry.
- **Recycled numbers.** Telecom operators reassign dormant numbers. If a parent account has not logged in for a configurable period, or the school marks the number as changed, require re-verification (the child's date of birth plus admission number, or school approval) before showing any child data.
- **Parents without smartphones.** The school can run fully on SMS and voice calls for such parents. No feature may require the app.
- **Pay and view without login.** A signed, short-lived link in an SMS or WhatsApp message opens one fee demand, receipt, circular, or report card, with a light check (the child's date of birth) and no account.
- **OTP delivery.** WhatsApp or SMS with fallback; rate limits per number, per IP, and per tenant; monitoring for SMS pumping fraud.

### 4.3 Roles (default templates; schools can create custom roles)
| Level | Roles |
|---|---|
| Platform | Super Admin, Platform Support, Platform Finance, Channel Partner (sees only the schools it brought in) |
| Organization | Chairman/Trustee (read-only), Group Admin |
| School leadership | Principal, Vice Principal, School Admin, Academic Coordinator (scoped to class groups) |
| Academic | Class Teacher, Subject Teacher, Exam Controller, Librarian, Counselor |
| Finance | Accountant (approves and reports), Cashier (collects fees only), Auditor (read-only books) |
| Operations | Receptionist/Front Office, Admission Counselor, Transport Manager, Bus Conductor, Hostel Warden, Store/Inventory Manager, Nurse, Gate Security, HR Manager |
| End users | Parent/Guardian, Student, Alumni |

### 4.4 Access rules (enforce in Policies, not in the UI)
- Parents see only their linked children, and only what the school has published (for example, results after the publish date).
- A **Class Teacher** has full access to their own section. A **Subject Teacher** sees only the sections and subjects they teach.
- Students see only their own data.
- Medical, counseling, disciplinary, salary, and Aadhaar data each need their own explicit permission.
- Financial actions such as refunds, receipt cancellation, concessions above a set threshold, manual accounting vouchers, and payroll finalization go through **maker-checker approval**.
- Phase 0 must produce the full **permission matrix** (role × module × action: view / create / edit / delete / approve / export).

---

## 5. India-Specific Compliance & Localization (required)

### 5.1 Data protection *(legal review)*
- **DPDP Act 2023 and DPDP Rules:** verifiable parental consent for children's data where required, purpose limitation, consent records, data access, correction, and erasure requests, breach-notification workflow, retention policies, and a data-export and deletion process when a tenant leaves. Flag the exemptions for educational institutions for legal review; do not assume them. The Rules were notified in November 2025 with a phased start; confirm the dates that apply.
- **Roles.** The school is the Data Fiduciary and Vidyamesh is the Data Processor. Provide a Data Processing Agreement for every school, a public sub-processor list, and consent and notice text the school can edit.
- **Children's data.** The Act restricts tracking, behavioural monitoring, and targeted advertising aimed at children, with limited exemptions for educational institutions. Bus GPS tracking, biometric or face-recognition attendance, and AI risk scores all touch this. Each needs a per-school switch, a recorded legal basis, and parental consent where required.
- **CERT-In directions.** Keep security logs for 180 days within India and support incident reporting within the mandated window.
- **Aadhaar:** optional. Default to storing only the last four digits; store the full number only if the school turns it on, encrypted, shown masked (XXXX-XXXX-1234), access-logged, and never used as a primary identifier. Schools generally cannot make Aadhaar a condition of admission.

### 5.2 Education regulation
- **APAAR ID**, **PEN**, and **UDISE+** codes on student and school records, with exports in UDISE+-friendly formats. Capture what UDISE+ asks for, including disability (CWSN) type, minority status, BPL status, and single-girl-child status.
- **Board support:** CBSE registration / LOC data export for Classes 9–12, board-specific report card templates, **NEP 2020 Holistic Progress Card (HPC)** support, and CBSE-style 9-point grading as a preset
- **RTE 25% quota:** flag RTE students, track reimbursement claims from the state, and report on them
- **Government scholarships:** pre-matric and post-matric applications and receipts per student, with the student's bank details (encrypted)
- **State fee regulation.** Several states regulate private school fees. Record the approved fee per class and year and warn when a fee structure exceeds it.
- **Statutory registers.** The Admission and Withdrawal Register (scholar register), attendance register, TC issue register, fee register, and stock register print in the format the state inspectorate expects. Entries are corrected by a dated amendment, never by overwriting.
- **Certificates:** Transfer Certificate (board and state formats, serial numbers; cancellation allowed, deletion not), Bonafide, Character, Conduct, Study, and Fee certificates, including a **tuition fee certificate for Section 80C claims**. DigiLocker integration is optional and later.
- **Teacher compliance.** Classification (PRT, TGT, PGT), teaching eligibility (B.Ed, CTET/TET), a service book, and a log of annual training hours.
- **POCSO and child safety.** Staff police verification and background checks; the child-protection, anti-bullying, and internal complaints committees with members and meeting records; and a confidential way for students and parents to report a concern that only the designated officer can read.
- **Affiliation and statutory compliance tracker.** A calendar of documents that expire or recur: fire safety, building safety, water and sanitation certificates, land documents, recognition and NOC, affiliation renewal, vehicle documents, staff statutory filings. Alerts go out before expiry. The website module can publish the CBSE "Mandatory Public Disclosure" page from this data.

### 5.3 Money and tax *(legal review)*
- **Financial year vs academic year:** receipt series, books of account, and financial reports follow the financial year (April–March); academic data follows the academic year.
- **GST:** core school fees are generally exempt, but some services may not be. GST applicability is configurable per fee head. Vidyamesh's own SaaS invoices carry 18% GST with GSTIN, support e-invoicing (IRN and QR) once turnover crosses the threshold, and track the TDS that schools deduct when paying.
- **Payroll statutory:** PF, ESI, Professional Tax (state-wise slabs), TDS, Form 16 data, and gratuity tracking
- **Donations** to the trust with 80G receipts and yearly donor statement data (optional module)

### 5.4 Messaging
- **SMS:** compliant with TRAI DLT (registered sender ID, template IDs, entity ID for each school)
- **WhatsApp:** official WhatsApp Business Cloud API or a BSP, approved templates only
- **Voice call / IVR broadcast** as a channel for parents who do not read messages

### 5.5 Formatting and languages
- INR with lakh/crore grouping (₹1,25,000.00), DD/MM/YYYY dates, IST, Indian states and districts master data, PIN code validation
- English, Tamil, and Hindi first (Tamil because the first market is assumed to be Tamil Nadu; see `DECISIONS.md` #18), with a framework ready for Telugu, Kannada, Malayalam, Marathi, Bengali, and Gujarati. Each guardian has a language preference. Printed documents must render Indic scripts correctly.

---

## 6. Platform Engines (build once in Phase 1, reuse everywhere)

1. **Approval workflow engine.** Configurable steps, approvers by role, amount thresholds, delegation, escalation after a time limit, and one "My Approvals" inbox. Used by refunds, concessions, receipt cancellation, vouchers, attendance edits, leave, purchase, payroll, TC, record corrections, and gate pass.
2. **Custom fields.** School-defined fields (text, number, date, choice, file) on students, staff, guardians, enquiries, and applications. They appear in forms, lists, filters, imports, exports, and the report builder.
3. **Document template engine.** One editor with merge fields for certificates, TCs, ID cards, receipts, report cards, letters, and payslips. Templates are versioned per school and support regional scripts. Every generated document stores the template version used and carries a QR code for verification.
4. **Charge posting API.** Any module (library fines, transport, hostel, canteen, uniform sales, certificate requests, ID card re-issue) posts a charge to the student's ledger through one service. No module writes fee rows directly.
5. **Accounting posting service.** Business events create journal entries through posting rules. No module writes journal lines directly (see Module K).
6. **Import and export framework.** Templates, validation preview, error file, dry run, rollback of a whole import batch, and an audit entry. It handles **historical data**: opening fee balances and arrears, opening account balances, past marks, old receipt and TC numbers, library stock.
7. **Messaging pipeline.** One queue for all channels with per-guardian language, channel fallback (WhatsApp, then SMS, then voice), quiet hours, opt-out by category, a priority lane for emergencies ("school closed today"), cost metering against the credit wallet, and an invalid-number flag fed back to the student record.
8. **Number sequences.** Admission, roll, receipt, voucher, TC, and employee numbers from a `number_sequences` table with row-level locking (prefix, year, padding, reset rule).
9. **Parent service requests.** A parent asks for a certificate, a duplicate ID card, a bus route change, a receipt copy, or a correction of a name or date of birth. Each request type has a form, an optional fee, an approval flow, and status tracking.

---

## 7. Modules

Each module lists its key features. The design step for each phase turns these into detailed functional requirements.

### A. Super Admin (Platform)
- Platform dashboard: organizations, schools, active/trial/expired subscriptions, total students, MRR/ARR, churn, pending approvals, expiring subscriptions, SMS/WhatsApp usage
- Organization and school onboarding: self sign-up → verification (documents, affiliation number) → approval → setup wizard
- **Implementation tracker** per school: a go-live checklist (data imported, DLT registration, WhatsApp templates approved, gateway KYC done, staff trained) with owner and dates. These approvals take days to weeks, so the checklist starts at sign-up.
- Subscription plans with **feature flags and usage limits** (students, schools, storage, SMS credits), plus trials, upgrades and downgrades, proration, renewals, grace period, and suspension (read-only)
- SaaS billing: GST invoices, TDS tracking, payment tracking, auto-reminders, and a dunning flow
- **SMS / WhatsApp credit wallet** per tenant, with usage metering and top-ups
- **Channel partners / resellers** with commission tracking
- **Adoption and health score** per school (active teachers, attendance marked %, parents logged in, fees collected online) to spot churn early
- **Training mode:** a sandbox copy with demo data for training staff without touching real records
- White-label mobile app per school or organization as a paid add-on
- Global announcements, release notes, support tickets with SLA, the impersonation tool, a public status page, and an in-app help centre with guided tours
- Platform settings, master data (boards, states, document types), email templates, audit logs
- Tenant lifecycle: suspension, reactivation, export of all data in open formats, deletion after the retention period

### B. School Administration & Setup
- School profile, branding (logo, colors, letterhead, signature, stamp), board, affiliation number, UDISE+ code, institution type
- Legal entities and bank accounts
- Academic years (create, activate, close, **year-end rollover wizard**), terms and semesters
- Classes, sections (shift, medium), streams, houses, batches, class capacity, room master
- Subjects: core, elective, and language groups (2nd and 3rd language), with **per-student subject selection**
- Grading schemes and assessment structure, configurable per board, class, and year
- School calendar, working days, holidays, events, weekly-off configuration, sudden-closure declaration
- Number series configuration
- Compliance and affiliation tracker (Section 5.2)
- Document vault for policies and circulars; settings for notifications, fees, attendance, and approval workflows

### C. Admissions & Enquiry (CRM)
- Enquiry capture from the website form, walk-ins, phone, and campaigns; source tracking; duplicate detection
- Lead pipeline: Enquiry → Campus Visit → Application → Entrance Test/Interaction → Offer → Fee Paid → Enrolled, with follow-up reminders and counselor assignment
- **Public online admission form** per school, with document upload, application fee payment, and status tracking
- Age eligibility rules per class as on a cut-off date, enforced at application
- Document checklist per class and category with verified/pending status
- Entrance test scheduling and marks, merit lists, waitlists, seat matrix per class (including RTE seats)
- One-click conversion of an admission into a student record, with no re-entry
- Admission reports and conversion funnel analytics

### D. Student Information System
- Full student profile: personal, contact, previous school, siblings, guardians, photo, documents, APAAR/PEN, category (General/OBC/SC/ST/EWS), religion, mother tongue, blood group, UDISE+ fields, custom fields
- **Enrollment history per academic year** (class, section, roll number, house, subjects, batches). Never overwritten.
- Admission number generation; ID cards with a QR code (bulk print, configurable templates)
- Section allocation at year start (balanced by gender, performance, house), roll number rules (alphabetical, by gender, by admission date), automatic house balancing
- Promotion (bulk; rule-based with detained and compartment handling once exams exist), section transfer, inter-campus transfer, withdrawal, strike-off for long absence, re-admission, TC issuance
- Corrections to name, date of birth, and category through approval, keeping the old value
- Alumni conversion; alumni portal with directory (by consent), events, and donations
- Disciplinary records, achievements, co-curricular activities, house points
- Medical information (allergies, conditions, emergency info, vaccinations), encrypted and permission-gated
- Counseling notes (Counselor only, confidential)
- Sibling linking and family view
- Bulk import, bulk update, advanced search and filters

### E. Parents & Guardians
- Multiple guardians per student and multiple children per guardian
- Contact and language preferences, primary contact, custody restrictions
- **Authorized pickup persons** with photos
- Parent portal and app: all children in one place, attendance, homework, timetable, results, fees and online payment, circulars, messages, leave applications, PTM booking, service requests

### F. Staff & Teacher Management
- One **staff** master for teaching and non-teaching staff
- Qualifications, experience, documents, department, designation, reporting manager, joining and relieving, teacher compliance data (Section 5.2)
- Teacher allocation: class teacher, subject-section assignment, workload view
- Duty rosters: bus duty, gate duty, break supervision, invigilation
- Staff attendance, leave, performance appraisal (configurable KRA and review cycles)
- Salary information restricted to HR, Accountant, and Principal

### G. Attendance
- Student attendance: daily or period-wise (configurable), with late arrival, early departure, half-day
- Fast mobile marking: all present by default, tap to mark absentees, works offline and syncs later. Each submission carries an idempotency key. Conflict rule: the latest teacher edit wins before lock; after lock, the approval flow applies.
- **Automatic SMS/WhatsApp/push to parents of absent students** at a configured cut-off time; a holiday or sudden closure cancels that day's alerts
- Attendance lock after N hours, edits by approval, every edit audit-logged
- Student leave requests from parents, with class teacher approval
- Staff attendance by app (with geofence), biometric/RFID device integration (pluggable adapters), or manual entry
- Student RFID or biometric attendance is optional and subject to Section 5.1
- Reports: daily summary, monthly register (government format), defaulters below a threshold, trends

### H. Academics
- Syllabus and chapter breakdown, lesson plans, syllabus completion tracking
- **Timetable:** manual builder, then **constraint-based auto-generation** (teacher availability, max periods per day, lab and room constraints, double periods)
- Substitution management that suggests free teachers when someone is on leave and notifies the substitute
- Digital **school diary / daily class log**
- Learning resources by class, subject, and chapter
- Optional online classes through Google Meet, Zoom, or MS Teams links, with attendance

### I. Homework & Assignments (one module)
- Homework (quick, daily) and assignments (graded, with submissions) in one entity with a type field
- Attachments, due dates, late submission rules, online submission, evaluation and feedback, status tracking
- Parent visibility and reminders

### J. Examinations & Report Cards
- Exam types and assessment structure (periodic tests, half-yearly, annual, internal, practicals, projects), configurable per board and class
- Exam schedules, hall tickets, seating plans, invigilation duty
- Mark entry (bulk grid and Excel import), absent/medical/exempt codes, **verification by a second person**, moderation and grace marks, and a **lock and publish workflow**. A correction after publish keeps the old report card version.
- Co-scholastic grades, remarks bank, NEP HPC components, competency- and rubric-based assessment mapped to learning outcomes
- Result calculation by configurable rules (weightage, best-of-N, rounding); ranking can be turned on or off
- Re-exam, compartment, and improvement exams; result withheld (fees or discipline) with a reason
- Report cards as bulk PDF on a queue, using board templates, with signatures, a verification QR code, attendance, and health data (height, weight)
- **Tabulation register** per class and a cumulative record across years
- Board exam results for Classes 10 and 12 entered or imported for analysis
- Progress analytics: subject-wise performance, comparison over time, at-risk students
- Optional: question bank and online tests (MCQ with auto-evaluation)

### K. Fees, Finance & Accounting

**Fee setup**
- Fee heads (each mapped to a legal entity, bank account, and income account), fee groups, fee structures per class, category, and academic year
- Installments (monthly, quarterly, term-wise, annual) with due dates
- Student-specific assignment, **pro-rata fees for mid-year admissions**, optional fees (transport, hostel, activities)
- Fee structure changes mid-year apply forward only; demands already paid are never recalculated
- Concessions and scholarships: sibling, staff ward, merit, RTE, need-based; rule-based or manual, with approval above a threshold
- Late fee rules: flat, per day, or slab, with a maximum cap and waiver approval

**Student ledger (demand and collection)**
- Fees are raised as demands on a per-student ledger; payments are allocated against demands
- **Allocation order** is configurable (default: oldest due first, then fee head priority); overpayments go to the student's advance balance
- **Arrears carry-forward** into the new academic year; opening balances at migration
- **Family payment:** one payment for all siblings, allocated per child
- **Refundable deposits** (caution or security) held as a liability and refunded or adjusted at withdrawal; a configurable **withdrawal refund policy**
- Advance payments and student wallet, partial payments, refunds and adjustments through approval

**Collection**
- Online: UPI, cards, net banking, UPI AutoPay / e-NACH mandates, payment links, **Bharat BillPay (BBPS)**, and virtual accounts so NEFT/RTGS transfers match automatically
- Counter: cash, dynamic UPI QR, cheque (including post-dated, with a deposit schedule), DD, NEFT/RTGS, POS, bank challan
- **Payment gateway abstraction:** Razorpay first, with Cashfree and PayU adapters. **Each school uses its own merchant account** (or split settlement such as Razorpay Route), so fee money goes to the school and not to the platform. Webhooks are signature-verified, idempotent, and reconciled.
- Gateway detail: who bears the convenience fee (school or parent, per mode), settlement reconciliation against the gateway's report, chargebacks and disputes, failed-but-debited payments, and a nightly job that re-checks pending transactions
- Receipts: auto-numbered per series, legal entity, and financial year, as PDF, WhatsApp, or email. Receipts are **cancelled, never deleted**, with a reason and an audit trail.
- Cheque bounce handling; **day-end cash closing** per cashier
- Automatic fee reminders, a defaulters list, and optional blocking of hall tickets or report cards for defaulters (configurable, with admin override)

**Accounting (full double-entry)**
- **Books per legal entity**, with the campus as a cost centre, so a trust can see one campus or all of them
- **Chart of accounts** seeded from a template for Indian school trusts (assets, liabilities, funds, income, expenses), editable per entity
- **Journal entries and lines** are the only source of balances. A posted entry is immutable; a mistake is fixed by a reversing entry. Debits must equal credits, enforced in the database.
- **Automatic postings** through the accounting posting service: fee demand, receipt, concession, refund, deposit, cheque bounce, gateway settlement and charges, payroll, purchase and goods received, asset depreciation, library fines, canteen sales
- **Manual vouchers:** receipt, payment, journal, and contra, with maker-checker approval and attachments
- **Accrual or cash basis** per entity, decided with the school's auditor *(legal review)*; this decides whether a fee demand or only a receipt creates income
- **Financial year** periods, period locking, year-end closing, opening balances carried forward and imported at migration
- **Statements:** day book, cash book, bank book, ledger, trial balance, Income and Expenditure account, Receipts and Payments account, balance sheet, fund-wise and campus-wise views, budget against actual
- **Bank reconciliation** with statement import and matching; TDS and GST ledgers on vendor payments; petty cash
- **Tally export**, because most school auditors work in Tally

**Reports:** collection (daily, monthly, by mode, by cashier), outstanding, concessions, head-wise, class-wise

**Optional:** canteen and prepaid wallet with point-of-sale and parent spending limits

### L. Communication
- Announcements, circulars, and notices targeted at school, class, section, batch, role, or individuals, with read receipts and acknowledgement
- Channels: in-app, push (FCM), email, SMS (DLT), WhatsApp, voice call. Each tenant chooses its channels and priority order.
- Template manager with variables and multi-language versions
- Emergency broadcast with priority delivery
- Parent–teacher messaging that the school controls: teacher office hours, no personal phone numbers shared, moderation, logs
- PTM slot booking
- Surveys, feedback forms, polls
- Event calendar and photo gallery per event
- Delivery reports and a cost and credit ledger per message

### M. Transport
- Vehicles, documents and expiry alerts (RC, insurance, fitness, permit, PUC), maintenance and fuel logs
- Drivers and attendants, with license expiry and police verification status
- Routes, stops, pickup and drop times, **stop-wise transport fees**
- Student allocation with capacity checks
- Bus attendance through a conductor app that works offline; an alert if a child boards and does not reach school, or the reverse
- Optional GPS tracking through a provider adapter, with a parent live-tracking view and arrival alerts

### N. Hostel / Boarding
- Hostels, blocks, rooms, beds; allocation and vacating
- Hostel fees, mess management, menu
- Hostel attendance, night roll call, outpass and leave approval with parent confirmation
- Visitor log per hostel

### O. Library
- Catalog with ISBN lookup, categories, copies, accession numbers, barcodes
- Issue and return by barcode scan, due dates, renewals, reservations, fines (through the charge posting API)
- Borrowing history, overdue alerts, stock verification

### P. Inventory, Assets & Purchase
- Item master and categories, stock in and out, reorder levels, multiple stores
- Vendors, purchase requests → approval → purchase order → goods received → stock, posted to the books
- Asset register with tags, assignment to rooms or staff, depreciation, maintenance and AMC tracking
- Optional sale of uniforms and books to students, linked to fees

### Q. HR & Payroll
- Departments, designations, recruitment (vacancy, applicants, interview, offer), employee lifecycle (onboarding, probation, confirmation, exit checklist with full and final settlement)
- Leave types and policies (accrual, carry-forward, encashment), holidays, approval workflow
- Salary structures (earnings and deductions, formula-based), monthly payroll run, **attendance-linked LOP**, arrears, loans and advances
- Statutory: PF, ESI, PT, TDS; payslips (PDF, emailed, in the app); bank transfer file export; Form 16 data
- Salary history, revisions, increments; payroll finalize and lock with maker-checker; posting to the books

### R. Front Office & Campus Safety
- Visitor management: registration, photo capture, host approval, badge, in and out times
- Student gate pass and early pickup, checked against the authorized pickup list and verified by a one-time code sent to the parent
- Postal dispatch and receipt register, phone call log, complaints and grievances with tracking
- Infirmary: health visits, medicine given, parent notification, health checkup records
- Incident log (injury, bus breakdown, evacuation drill)

### S. Pre-primary & Daycare
- Daily activity report per child (meals, nap, mood, toilet, activities) with photos, sent to parents
- Observation-based assessment (checklists and milestones), not marks
- Daycare and after-school enrollment with hourly or monthly billing and a check-in and check-out log tied to authorized pickup

### T. Reports & Analytics
- Prebuilt reports for every module, each with filters, sorting, and export to Excel and PDF
- Role dashboards with real, drill-down KPIs
- **Custom report builder** (entity, columns, filters, grouping) with saved and scheduled reports by email
- Organization-level consolidated reports across campuses
- Statutory exports (UDISE+, board registration data) and statutory registers

### U. School Website (optional add-on)
- A simple CMS with templates: home, about, admissions (linked to the online form), gallery, news, contact, mandatory public disclosure
- Hosted on a subdomain or custom domain

### V. AI-Assisted Features (final phase; teachers and admins review all output)
- At-risk student early warning combining attendance, marks trends, and homework completion
- Fee default risk scoring and smart reminder timing
- Draft report card remarks for teachers to edit and approve
- Translating circulars into regional languages
- Question paper generation from the syllabus and question bank
- Natural-language questions over the school's own data, with permission checks
- **Do not send personal student data to third-party AI services** without a DPA, a tenant opt-in, and minimization or pseudonymization

---

## 8. Dashboards (all numbers live, all cards clickable through to detail)

- **Super Admin:** organizations and schools, subscriptions, total students, MRR and revenue trend, pending approvals, recent sign-ups, expiring subscriptions, open tickets, messaging usage, school health scores
- **Chairman / Group Admin:** comparison across campuses for strength, attendance, collection, outstanding fees, and financial position
- **Principal / School Admin:** strength by class, today's student and staff attendance, fee collection today and this month, outstanding fees, upcoming exams and events, recent admissions, enquiry funnel, pending approvals, compliance items expiring, birthdays
- **Teacher:** today's timetable and substitutions, attendance to mark, homework to evaluate, upcoming exams and pending mark entry, class performance, messages
- **Accountant / Cashier:** today's collection by mode, pending cheques, defaulters, refund approvals, unreconciled settlements, day-end closing, cash and bank balances
- **Parent:** switch between children, today's attendance, homework due, fee dues with a Pay Now button, latest results, circulars, bus status
- **Student:** timetable, attendance %, homework, results, resources, announcements
- **Other roles** (Librarian, Transport, Receptionist, Warden, HR): one dashboard for each role's daily tasks

---

## 9. UI/UX Requirements

- Premium, clean, minimal SaaS interface; responsive; mobile-first for the parent, student, and teacher portals
- Brand tokens: Primary `#244B9B`, Secondary `#4169D8`, Background `#F7F9FC`, Text `#202B3C`, Border `#E5EAF2`, Success `#16A36A`, Warning `#F2A93B`, Danger `#DC4C4C`. Each school's branding sets its logo and an optional accent color only.
- A modern sans-serif with good Indic fallbacks (for example Inter with Noto Sans Devanagari, Tamil, and others)
- **App shell:** collapsible sidebar (a drawer on mobile), top bar, school/role switcher, academic year switcher, global search (Ctrl/Cmd+K) across students, staff, and receipts, notification center, approvals inbox, profile menu, breadcrumbs
- **Shared component library first**, built in Phase 1: DataTable (server-side pagination, sort, filter, column chooser, bulk actions, export), form controls with validation messages, modals, drawers, stat cards, chart wrappers, file uploader, date pickers in DD/MM/YYYY, INR input, empty, loading, and error states, a confirm dialog, and `v-can` permission directives
- Accessibility: WCAG 2.1 AA, keyboard navigation, visible focus, sufficient contrast
- Performance: first load under 3s on a 4G phone, lazy-loaded routes, skeleton loaders, and the mobile budget in Section 3.5
- Light theme by default; build dark mode on tokens so it can be added later

---

## 10. Data Architecture Principles

- Every tenant-owned table has `organization_id` and, where relevant, `school_id`, with foreign keys, RLS policies, and composite indexes that start with `school_id`.
- Avoid PHP reserved words in model names: use `SchoolClass` or `Grade` rather than `Class`.
- Key entities include organizations, legal_entities, bank_accounts, schools, users, school_user (memberships), roles, permissions, plans, subscriptions, invoices, partners, academic_years, terms, classes, sections, batches, subjects, class_subjects, students, **student_enrollments** (per year), guardians, guardian_student, staff, departments, designations, admission_enquiries, admission_applications, attendance_sessions and attendance_records, timetables and timetable_slots, substitutions, homework and homework_submissions, exams, exam_schedules, assessment_components, marks, grade_scales, report_cards, fee_heads, fee_structures, fee_installments, student_fee_demands, concessions, payments, payment_allocations, receipts, refunds, deposits, accounts (chart), journal_entries, journal_lines, vouchers, fiscal_periods, bank_statements, announcements, notifications, message_logs _(decision 65: `messages`)_, vehicles, routes, stops, transport_allocations, hostels, rooms, hostel_allocations, books, book_copies, library_transactions, inventory_items, stock_movements, vendors, purchase_orders, assets, salary_components, salary_structures, payroll_runs, payslips, leave_types, leave_requests, certificates, visitors, documents, document_templates, custom_fields _(decision 19: a `custom_fields` column on each entity, with definitions in `custom_field_definitions`)_, approval_requests, service_requests, compliance_items, number_sequences, consents, and audit_logs.
- **Money:** `NUMERIC(14,2)`, never floating point. Use `brick/money` for arithmetic.
- **Do not store derived totals** that can drift. Calculate them, or cache them with clear invalidation. Account balances come from journal lines. The exception is posted financial documents (receipts, payslips, vouchers), which are immutable snapshots.
- Soft deletes for master data. Financial and academic records are **never hard-deleted**; they are reversed or cancelled.
- Encrypt sensitive columns (Aadhaar, medical, bank account, PAN) with Laravel encrypted casts, and use a blind index where they need to be searchable.
- Every table has timestamps, plus `created_by` and `updated_by` where it helps the audit trail.
- **Capacity model.** At the target scale, `attendance_records`, `message_logs`, `notifications`, `journal_lines`, and `audit_logs` reach very large row counts. Phase 0 specifies partitioning (by month or year), archiving, and retention for each, and routes heavy reports to a read replica.
- Provide migrations, models, relationships, factories, and seeders. Seed a demo organization with 2 schools, about 600 students, staff, a full year of attendance, fees with balanced books, and exams, all with realistic Indian data.

---

## 11. Security Requirements

- Sanctum auth, bcrypt or argon2 password hashing, secure and HttpOnly cookies, CSRF protection for the SPA, strict CORS
- RBAC through Policies and Gates on **every** endpoint, enforced on the server
- Tenant isolation as described in Section 2, with automated tests that try to access other tenants by guessing IDs (IDOR tests)
- ULIDs in public URLs and API routes instead of sequential IDs
- Rate limiting per IP, user, and tenant; OTP abuse protection
- File uploads: MIME and extension allow-lists, size limits, virus scanning hook (ClamAV), private storage, signed time-limited URLs
- Audit log of who did what and when (old value → new value) for sensitive and financial actions, impersonation, exports, and logins
- Log every bulk export of personal data
- Security headers (CSP, HSTS), dependency vulnerability scanning in CI, secrets only in the environment or a secrets manager
- Backup and recovery, documented and tested; a per-tenant data export tool
- A threat model covering cross-tenant access, parent account takeover through recycled numbers, payment tampering, and bulk data export

---

## 12. Non-Functional Requirements

- **Scale target:** 1,000+ schools, schools with 10,000+ students, and 500 concurrent users per school at peak (morning attendance and fee due dates)
- **Performance:** p95 API latency under 300 ms for standard reads. Heavy work (report cards, bulk messages, payroll, imports, exports) runs on queues with progress tracking.
- **Peak-load test** before each go-live phase, simulating morning attendance and a fee due date, with the result recorded
- **Availability:** 99.9% target on the Standard and Scale profiles; zero-downtime deployments
- **Observability:** error tracking, slow query logs, queue monitoring, health check endpoint
- **Offline tolerance:** attendance marking and viewing recent data work without a connection
- **API-first:** every feature is available through the versioned API, with OpenAPI documentation

### Code standards
- **Backend:** thin controllers → Form Request → Service or Action class → Model. Policies for authorization, API Resources for output, Events and Listeners for side effects, Enums for statuses. No duplicated business logic.
- **Frontend:** Options API components. API calls live in `src/api/<module>.js`. Pinia holds only shared state. Each module lives in `src/modules/<module>/{pages,components,routes.js,store.js}`. Avoid mixins; use plain helper modules. _(Changed by decision 30: one Laravel project, so `src/` is `resources/js/`.)_
- Every list supports pagination, search, filters, and sorting on the server side.
- Every screen handles the loading, empty, error, success, and no-permission states.
- Consistent naming, documented public methods, no commented-out dead code
- Conventional commits; one feature branch per module

---

## 13. Development Roadmap

**Priority: the fastest path to a live school.** Schools change software at the start of a session (April or June) and decide between December and March. A school that cannot collect fees on day one will not switch. Start each pilot school's DLT, WhatsApp, and gateway registrations while Phase 1 is being built.

| Phase | Scope | Outcome |
|---|---|---|
| **0. Architecture** | Everything in Section 15, detailed for Phases 1–4a. No feature code. | Approved blueprint |
| **1a. Foundation** | Repo and Docker setup, CI, deploy to the Lite profile, auth (password, OTP, 2FA), tenancy with RLS, memberships and switcher, RBAC with permission matrix, app shell, shared component library | A user can log in to an empty, isolated workspace |
| **1b. Platform** | Super Admin (organizations, schools, plans, feature flags, approval, implementation tracker), school setup wizard, branding, settings, platform engines (Section 6), audit log, file storage | A school can sign up, be approved, and be configured |
| **2. School Setup & People** | Academic years, classes, sections, batches, subjects, streams, students and enrollments, guardians, staff, **Excel import wizard** with opening balances, TC, manual bulk promotion and rollover | A school can move its data in from Excel |
| **4a. Fee Collection** | Fee setup, student ledger, concessions, counter and online collection, gateway, receipts, reminders, defaulters, refunds, day-end closing, chart of accounts, journal, automatic postings | A school can collect fees with correct books |
| **3a. Daily Operations core** | Attendance with parent alerts, circulars and messaging (SMS, WhatsApp, push), basic staff leave, parent and teacher app (PWA and Capacitor) | **First school live → commercial MVP** |
| **3b. Daily Operations rest** | Homework and diary, manual timetable and substitution, student portal, ID cards, other certificates, service requests | Usable every day by teachers and parents |
| **4b. Accounting** | Manual vouchers, statements, closing, bank reconciliation, budgets, expenses, Tally export, finance reports | Auditor-ready books |
| **5. Examinations** | Assessment setup, mark entry, results, report cards, HPC, hall tickets, re-exams, rule-based promotion, analytics | First full term cycle |
| **Pilot review** | Two or three pilot schools run a full term; their feedback reorders what follows | Validated priorities |
| **6. Admissions CRM & Website** | Enquiries, online admission form, entrance tests, funnel, website CMS | Growth tools for schools |
| **7. Operations** | Transport, library, inventory and purchase, hostel, front office, gate pass, infirmary, pre-primary and daycare, compliance tracker | Full campus operations |
| **8. HR & Payroll** | Staff attendance, full leave policy, recruitment, payroll with statutory deductions, payslips, appraisals | Back-office complete |
| **9. Advanced** | Timetable auto-generation, custom report builder, white-label apps, partner portal, GPS, biometric adapters, DigiLocker, canteen, donations, AI features, public API and webhooks | Differentiation |

For **each phase**, deliver:
1. Functional requirements and user stories with acceptance criteria
2. Changes to the database schema and ERD
3. Migrations, models, factories, and seeders
4. API endpoints, documented in OpenAPI
5. Policies, RLS policies, and permission seeds
6. Vue pages, components, routes, and stores
7. Validation on both server and client
8. Automated tests (Section 14)
9. Updates to the setup, deployment, and user documentation
10. A demo script: the steps to show the phase working with seed data

---

## 14. Definition of Done (every module)

- [ ] All listed features work end to end against the database, with no placeholders
- [ ] Server-side authorization is checked for every role in the matrix
- [ ] Tenant isolation test passes (cross-school read and write both fail with 403 or 404; a query with no tenant setting returns nothing)
- [ ] Queued jobs and scheduled commands run with tenant context, covered by a test
- [ ] Pest feature tests cover the happy path, validation failures, and permission denial
- [ ] Unit tests cover the calculations (fees, late fees, allocation, postings, results, payroll)
- [ ] Money paths have a test for concurrent requests (double submit, duplicate webhook), and the books balance after every test
- [ ] At least one Playwright end-to-end test covers the module's main user journey
- [ ] Lists have pagination, search, filters, sorting, and export where relevant; no N+1 queries (query counts asserted)
- [ ] Screens handle the loading, empty, error, and no-permission states
- [ ] Layout works at 360px mobile width and on desktop; automated accessibility check (axe) passes
- [ ] No hardcoded user-facing strings; everything goes through vue-i18n and Laravel lang files
- [ ] Printed output checked with Hindi and one Dravidian-script sample
- [ ] Sensitive actions are audit-logged
- [ ] Migrations run forward and roll back cleanly on seeded data
- [ ] Seed data demonstrates the module realistically
- [ ] `PROGRESS.md` and the API documentation are updated

---

## 15. Phase 0 Deliverables (produce these first, then STOP for approval)

1. **Requirement analysis:** your reading of this spec, open questions, and assumptions
2. **System architecture diagram:** SPA, mobile apps, API, queues, Redis, PostgreSQL, object storage, Gotenberg, gateways, SMS and WhatsApp providers, WebSockets
3. **Multi-tenant strategy:** context resolution, scoping, RLS policies and database roles, domain routing and cookies, tenant context in jobs, roles above the school, isolation tests, the path to dedicated databases
4. **ERD** grouped by module (Mermaid): detailed for Phases 1–4a, outline for the rest
5. **Module dependency diagram**
6. **Folder structure** for the backend and frontend
7. **Authentication flows:** staff login, parent OTP login, 2FA, school switching, impersonation, mobile token auth, recycled-number re-verification (sequence diagrams)
8. **Role and permission matrix:** role × module × action
9. **Key workflow diagrams:** admission to enrollment, fee collection and reconciliation, the exam result publishing lifecycle, year-end promotion and rollover, TC issuance
10. **Fee ledger and accounting design:** demand, allocation, arrears, deposits, refunds, chart of accounts template, and posting rules, with worked examples in INR
11. **Design of the platform engines** in Section 6
12. **Integration plan:** payment gateways, SMS (DLT), WhatsApp, voice, email, FCM, biometric, GPS, each behind an adapter interface
13. **Hosting plan:** the chosen provider, the Lite profile's Docker Compose layout, backup and restore procedure, and the monthly cost estimate _(Changed by decision 28: provider deferred.)_
14. **Capacity and data-volume model** with the partitioning and archiving plan
15. **Compliance register:** each legal item, its source, the feature that covers it, and its review status
16. **School onboarding checklist** with realistic lead times for DLT, WhatsApp, and gateway approvals
17. **Threat model** for the risks in Section 11
18. **Detailed roadmap** with an estimated size for each phase and the risks
19. **List of open decisions** for the product owner

After approval, start **Phase 1a**.

---

## 16. Decisions

### Confirmed by the product owner
| Decision | Choice |
|---|---|
| Database | PostgreSQL with row-level security |
| Accounting scope | Full double-entry |
| Delivery priority | Fastest path to a live school, in the order in Section 13 |

### Defaults (use until the product owner says otherwise)
| Decision | Default |
|---|---|
| Language | JavaScript with JSDoc |
| Native app | Capacitor wrapping the Vue PWA |
| First payment gateway | Razorpay, each school on its own merchant account |
| PDF service | Gotenberg |
| Hosting | Lite profile on DigitalOcean Bangalore _(Changed by decision 28: deferred until the system runs locally.)_ |
| Global search | PostgreSQL full-text first; a search engine when one school outgrows it |
| Aadhaar | Last four digits only unless the school turns on full storage |
| Late fee | None until the school configures a rule |
| Payment allocation | Oldest due first, then fee head priority |
| Ranking on report cards | Off |
| Attendance mode | Daily, once per day, lock after 24 hours |

### Deferred by the product owner (do not ask again; build so the choice can be made later)
| Decision | How to build until it is decided |
|---|---|
| Accrual or cash basis of accounting | A setting per legal entity. Write and test posting rules for both bases. A new entity cannot post its first entry until the basis is chosen, and the basis cannot change once entries exist in an open financial year. |
| SMS, WhatsApp, and voice provider | Build against the adapter interfaces only. Ship a log/fake driver for development and tests, so no feature waits for a provider. Choose a provider before the first pilot school starts its DLT and WhatsApp registration. |
| Vidyamesh pricing model and plan limits | Plans, prices, features, and limits are data that Super Admin edits, never constants in code. Seed placeholder plans clearly named as samples. |

---

## 17. Final Goal

Vidyamesh should be a secure, reliable, multi-school SaaS platform that an Indian school can adopt in days: import its data, go live with fees, attendance, and communication, and then grow into academics, operations, HR, and analytics. All of this should work on any phone, in the school's own language, under its own brand, with books an auditor accepts, and in line with Indian regulations.
