# 18 – Detailed Roadmap, Sizes, and Risks

Phase 0 deliverable 18. `docs/PLAN.md` holds the task checklists. This document adds, for each phase, the size broken down by milestone, what it depends on, what must be arranged outside the code, and the risks specific to that phase.

## 1. How to read the sizes

- Sizes are in **developer-weeks**: one week of focused, full-time work by an experienced developer using AI assistance.
- **This team is the product owner and Claude.** Claude writes and tests code only during working sessions that the product owner starts, and every phase stops for the product owner's review. So calendar time = developer-weeks ÷ (the share of a full week actually worked) + review time. That ratio is unknown until it is measured.
- **Phase 1a is the calibration.** At its end, the actual effort is compared with the 4 weeks estimated, and every later size in this document is scaled by that ratio.
- Sizes include tests, documentation, and the demo script, because the Definition of Done requires them. They do not include waiting for outside approvals or reviews.
- Confidence: **High** = well understood, few unknowns; **Medium** = rules known in outline; **Low** = depends on information not yet available.

## 2. Summary

| Phase | Size | Confidence | Running total |
|---|---|---|---|
| 0. Architecture | 2 | High (nearly complete) | 2 |
| 1a. Foundation | 4 | Medium | 6 |
| 1b. Platform | 5 | Medium | 11 |
| 2. School Setup & People | 5 | Medium | 16 |
| 4a. Fee Collection | 6 | Low until an accountant and a real fee structure are seen | 22 |
| 3a. Daily Operations core | 5 | Medium | 27 |
| **First school live** | | | **27** |
| 3b. Daily Operations rest | 4 | Medium | 31 |
| 4b. Accounting | 5 | Low | 36 |
| 5. Examinations | 6 | Low until real report cards are seen | 42 |
| **First full term covered** | | | **42** |
| 6. Admissions CRM & Website | 5 | Medium | 47 |
| 7. Operations (seven modules) | 9 | Medium | 56 |
| 8. HR & Payroll | 6 | Low | 62 |
| 9. Advanced | 12 or more | Low | 74+ |

## 3. Phase by phase

### Phase 1a – Foundation (4 weeks)

| Milestone | Size | Notes |
|---|---|---|
| M1 Repository and delivery pipeline | 0.75 | Scaffolding, Docker, CI, first deploy, backup and restore drill |
| M2 Tenancy core | 1.0 | The highest-risk item in the project; done before anything is built on it |
| M3 Identity and login | 1.0 | Six flows from document 07 |
| M4 Roles and permissions | 0.5 | Registry, resolver, seeding from the matrix |
| M5 App shell and component library | 0.75 | DataTable is the largest single component |

**Needs from outside:** hosting account; `vidyamesh.in` DNS moved to Cloudflare; GitHub repository; Sentry account. **Start now:** D-U-N-S number application for the app store accounts.

**Risks**
- Row-level security interacts badly with some Laravel features (queue workers reusing connections, tests wrapped in transactions, the permission package's caching). *Mitigation:* a one-day spike at the start of M2 that proves sessions, jobs, and tests work with the real roles before the helper is finalised.
- The component library grows without limit. *Mitigation:* build only what Phase 1b screens need; add components when a module first needs them.

### Phase 1b – Platform (5 weeks)

| Milestone | Size | Notes |
|---|---|---|
| M1 Engines part 1 (audit, files, sequences, approvals, custom fields) | 1.5 | Approvals is the largest |
| M2 Messaging and documents | 1.5 | Template editor with preview; Gotenberg with Indic fonts |
| M3 Super Admin | 1.25 | Console, plans and flags, sign-up to approval, tracker, impersonation |
| M4 School setup wizard and import engine | 0.75 | Engine only; importers come in Phase 2 |

**Needs from outside:** company details for invoices; a decision on sample plans (placeholder is fine); Tamil translations of the interface reviewed by a native reader.

**Risks**
- Tamil and Hindi rendering in PDFs (conjuncts, line height, font fallback). *Mitigation:* a print test in week one of M2, before any template is designed.
- The template editor becomes a product in itself. *Mitigation:* first version is an HTML and CSS editor with a field list and live preview; a visual editor is Phase 9.
- Engines built without a real consumer turn out wrong. *Mitigation:* each engine is exercised by a Phase 1b feature (approvals by sign-up approval; documents by the SaaS invoice; messaging by invitations and OTP).

### Phase 2 – School Setup & People (5 weeks)

| Milestone | Size |
|---|---|
| M1 Academic structure | 0.75 |
| M2 Students and guardians | 1.5 |
| M3 Staff | 0.75 |
| M4 Import wizard and importers | 1.0 |
| M5 Year cycle basics, TC, registers | 1.0 |

**Needs from outside:** two or three real schools' Excel files (anonymised is fine) to shape the importers; a Tamil Nadu TC and admission register sample for State board, Matriculation, and CBSE; **legal review of the data protection rows** before any real student data is stored.

**Risks**
- Real spreadsheets are far messier than expected (merged cells, several students per row, mixed scripts). *Mitigation:* collect samples before M4; the importer is forgiving and reports rather than rejects.
- Guardian matching creates wrong sibling links (shared numbers) or duplicates. *Mitigation:* matching suggests, a person confirms; merge and unlink tools exist from the start.
- TC format differs by management type and board. *Mitigation:* templates, not code; three presets.

### Phase 4a – Fee Collection (6 weeks)

| Milestone | Size |
|---|---|
| M1 Accounting core | 1.0 |
| M2 Fee setup | 1.0 |
| M3 Student ledger and allocation | 1.0 |
| M4 Counter collection and day-end | 1.0 |
| M5 Online collection and reconciliation | 1.25 |
| M6 Follow-up, refunds, reports | 0.75 |

**Needs from outside:** **accountant review of document 10** before M1; real fee structures and receipts from two schools; a gateway test account; the accrual-or-cash decision for the first school before it goes live (not before the build).

**Risks**
- This is the phase where a mistake costs a school money. *Mitigation:* worked examples become tests first; concurrency and duplicate-webhook tests; nightly reconciliation from the first day; a parallel run at the first school.
- Schools' fee rules have exceptions the model does not anticipate (fee by distance slab, by sibling order, by admission year). *Mitigation:* the applicability rules on structures and the charge posting API cover most; anything else is collected during onboarding and designed before being promised.
- Building for both accounting bases doubles the posting rules. *Mitigation:* accepted, since the decision is deferred; the shared test fixtures keep the cost down.
- Gateway onboarding for trusts is slow. *Mitigation:* counter collection is complete without it; start the school's application at sign-up.

### Phase 3a – Daily Operations core (5 weeks)

| Milestone | Size |
|---|---|
| M1 Attendance with offline marking | 1.25 |
| M2 Communication with real providers | 1.25 |
| M3 Portals, PWA, and store apps | 1.75 |
| M4 Go-live readiness | 0.75 |

**Needs from outside:** the messaging provider chosen and Vidyamesh's account approved; store accounts open; a first school's DLT, WhatsApp, and gateway approvals done; privacy policy and store listing text.

**Risks**
- Store review rejects or delays the app. *Mitigation:* submit a minimal build early in M3; the PWA covers the gap; Android first, iOS when approved.
- Offline sync conflicts lose a teacher's marking. *Mitigation:* idempotency keys, a visible "not yet synced" state, and a test matrix of offline and conflict cases.
- Absence alerts go out wrongly (holiday, late marking) and parents lose trust on day one. *Mitigation:* alerts need a submitted session, respect the calendar, and the school runs three days in "preview only" mode where alerts are listed but not sent.
- Low-end phones. *Mitigation:* the bundle budget is checked in CI from the first portal screen.

### Phase 3b – Daily Operations rest (4 weeks)

Homework 0.75; class log 0.5; timetable and substitution 1.25; student portal 0.25; ID cards and certificates 0.5; service requests 0.25; parent-teacher messaging and PTM 0.5.

**Risk:** the manual timetable builder's clash detection is harder than it looks. *Mitigation:* clash rules (teacher, room, section) are built and tested as a service first; the drag-and-drop screen comes second.

### Phase 4b – Accounting (5 weeks)

Vouchers and approval 1.0; books and ledgers 1.0; statements 1.0; closing and opening balances 0.75; bank reconciliation 0.75; budgets, petty cash, Tally export 0.5.

**Needs from outside:** the auditor's preferred statement formats; a sample Tally company to test the export against.

**Risk:** statement formats for trusts differ between auditors. *Mitigation:* statements are grouped by a configurable schedule mapping, not a fixed layout.

### Phase 5 – Examinations (6 weeks)

Assessment setup 1.0; schedule, hall tickets, seating 0.75; mark entry, verification, lock 1.25; result rules 1.0; report cards and HPC 1.25; re-exams and promotion rules 0.5; analytics 0.25.

**Needs from outside:** real report cards and assessment patterns for Tamil Nadu State board, Matriculation, and CBSE, for primary, middle, and secondary classes; review by an examination in-charge from each.

**Risk:** every school wants its own report card. *Mitigation:* the rule engine and the template engine are separate; three presets ship; a school's own layout is a template job, not a code change. This is the phase most likely to exceed its size.

### Pilot review

Two or three schools complete a term. The backlog for Phases 6 to 9 is re-ordered and re-sized from what they actually asked for. Budget two weeks for fixes that only real use reveals.

### Phases 6 to 9

| Phase | Breakdown | Main risk |
|---|---|---|
| 6 (5) | CRM 1.5; public form and payments 1.25; tests and seats 0.75; conversion 0.5; website 1.0 | Public forms attract spam and abuse; rate limits and CAPTCHA from the start |
| 7 (9) | Transport 1.75; library 1.25; inventory and purchase 1.75; hostel 1.25; front office 1.25; pre-primary 1.0; compliance tracker 0.75 | Seven modules at Definition of Done; build in the order pilot schools ask for, and stop when demand stops |
| 8 (6) | Staff attendance 1.0; leave policy 0.75; salary and payroll run 2.0; statutory 1.25; payslips and bank file 0.5; appraisals 0.5 | Statutory rules change yearly; a payroll specialist reviews before release |
| 9 (12+) | Timetable generation 2.5; report builder 2.0; white-label pipeline 1.5; partner portal 1.0; devices and GPS 1.5; AI features 2.5; public API 1.0 | Each item is optional and decided on demand |

## 4. Work outside the code, by when

| Item | Owner | Needed by |
|---|---|---|
| Hosting, domain DNS, GitHub, Sentry | Product owner | Start of 1a |
| D-U-N-S number, then Google and Apple developer accounts | Product owner | Apply in 1a; needed in 3a |
| Company and GST details | Product owner | 1b |
| Tamil interface review by a native reader | Product owner | 1b, then each phase |
| Sample Excel files, TCs, registers from schools | Product owner | Before 2 |
| Lawyer: data protection rows, terms, DPA, privacy notice | Product owner | Before 2 holds real data |
| Accountant: document 10 and tax rows | Product owner | Before 4a |
| Sample fee structures and receipts | Product owner | Before 4a |
| Gateway test and partner accounts | Product owner | 4a |
| Messaging provider chosen and onboarded | Product owner | Before 3a |
| First pilot school identified | Product owner | During 2 |
| That school's DLT, WhatsApp, gateway applications | School, guided | At the school's sign-up |
| Sample report cards; exam in-charge review | Product owner | Before 5 |
| Pricing and plans | Product owner | Before the first paying school |

Several of these have longer lead times than the phase they block. The list is ordered by when to *start*, not when they are needed.

## 5. Project-level risks

| Risk | Likelihood | Impact | Response |
|---|---|---|---|
| The real pace is much slower than the sizes | Medium | High | Measure in 1a; re-plan honestly; cut scope from 3a before quality from 4a |
| No pilot school by the time the product is ready | Medium | High | Start conversations during Phase 2 with the demo; a school's real data improves every later phase |
| Outside reviews (lawyer, accountant) are skipped to save time | Medium | High | They are exit criteria in `PLAN.md`, not optional |
| The spec is broader than one small team can finish | High | Medium | Phases 6 to 9 are demand-led after the pilot review; nothing there is promised to a school before it is built |
| Knowledge lives only in conversation history | Medium | Medium | Everything decided goes into `DECISIONS.md`, conventions into `CLAUDE.md`, status into `PROGRESS.md`, so any session can resume from the repository alone |
| AI-written code that passes tests but hides a flaw | Medium | High | Isolation, role, and money tests are generated from the documents, not hand-picked; architecture tests; the product owner reviews each demo script against the spec; an outside code review before the first paying school |
| A dependency or framework release changes behaviour mid-project | Low | Medium | Versions pinned; upgrades done between phases, never within one |
| Single-server outage during a school day | Low | High | Document 13: rehearsed restore; move the database to a managed service at the first paying school |

## 6. Decision points

| When | Decision |
|---|---|
| End of Phase 0 | Approve the architecture; confirm defaults in document 19 |
| End of Phase 1a | Re-estimate everything from the measured pace; confirm the hosting provider |
| End of Phase 2 | Pilot school named; legal review done; go or no-go on storing real data |
| End of Phase 4a | Accountant sign-off; parallel-run plan with the pilot school |
| End of Phase 3a | Go-live |
| Pilot review | Order and scope of Phases 6 to 9 |
