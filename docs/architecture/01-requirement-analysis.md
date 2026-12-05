# 01 – Requirement Analysis

Phase 0 deliverable 1. My reading of `docs/SPEC.md`, the assumptions I am making, the risks I see, and the questions that need an answer.

_Updated 05/12/2026 to match decisions 16–18, 27, 28, 62 and the state of Phase 1b._

## 1. What Vidyamesh is

A school ERP sold as a service to Indian schools. One installation serves many customers. A customer is an **organization** (a trust or society) that runs one or more **schools**. The product covers a student's whole time at school, the school's money, its staff, and its daily operations, and it reaches parents mainly through a phone.

Three things decide whether a school buys and stays:

1. **It can move in quickly.** The school's data is in Excel or another ERP. Import has to be guided, forgiving, and reversible.
2. **Fees work from day one.** Collection at the counter and online, correct receipts, defaulter follow-up, and books an auditor accepts.
3. **Parents use it.** Absence alerts, circulars, and fee payment on any phone, in their language, with or without the app.

Everything else (exams, admissions, transport, payroll) deepens the product after those three work.

## 2. Scope by priority

| Priority | Scope | Phase |
|---|---|---|
| Must have for the first live school | Tenancy, login, roles, Super Admin, school setup, students, guardians, staff, import, fee collection with accounting postings, attendance with alerts, circulars and messaging, parent and teacher apps | 0, 1a, 1b, 2, 4a, 3a |
| Must have within the first term | Homework, diary, timetable, certificates, full accounting statements, examinations and report cards | 3b, 4b, 5 |
| Grows the product | Admissions CRM, website, transport, library, inventory, hostel, front office, pre-primary, HR and payroll | 6, 7, 8 |
| Differentiators | Timetable generation, report builder, white-label apps, GPS, biometric, AI features, public API | 9 |

## 3. Requirements that shape the architecture

These are the requirements that cannot be added later without rework, so the foundation is built around them.

| Requirement | Consequence for the design |
|---|---|
| Many organizations in one database, with proof of isolation | Tenant context on the server, model scopes, and PostgreSQL row-level security; isolation tests in CI (document 03) |
| A person can be a teacher in one school and a parent in another | One global `users` table and a memberships table; roles are per scope (document 03, 07) |
| Organization-level users act across campuses | Three scopes (platform, organization, school) for both data access and permissions |
| Each school has its own address and may bring its own domain | Host-based tenant resolution, automatic certificates, host-only cookies, handoff between domains |
| Money must be exact and auditable | `NUMERIC(14,2)` and `brick/money` (decision 62), amounts as decimal strings in the API; immutable posted documents; double-entry journal as the only source of balances |
| One campus collects for several legal entities | Fee heads map to a legal entity and bank account; receipt series and books follow |
| Parents on weak phones and networks, some with no smartphone | Small mobile bundle, offline attendance and reading, SMS and voice as first-class channels, pay-by-link without login |
| Printed documents in Indian languages | Gotenberg (Chromium) with embedded Indic fonts, templates in a Twig sandbox (decisions 69, 71); names stored in regional script |
| Heavy jobs (bulk PDFs, imports, mass messages) | Queues with progress tracking; a separate PDF service; tenant context carried into every job |
| Runs on one cheap server first, and on AWS later | Every heavy component behind a driver; no feature depends on a service the Lite profile lacks (document 13). The provider is chosen after the system runs locally (decision 28). |
| Schools must be able to leave | Per-tenant export in open formats and deletion after retention |
| Indian law on children's data | Consent records, per-school switches for tracking features, access logs, data kept in India |

## 4. Assumptions

I am proceeding on these unless told otherwise.

1. **The first customers are private unaided schools** on CBSE or a State board, with 300 to 3,000 students. Government and aided schools (mid-day meal, government salary systems) are not a target for the first year.
2. **The first pilot schools are known to the team** and will share real (anonymised if needed) Excel files, fee structures, receipts, and report cards during Phases 1 and 2. Designing these from imagination is the largest quality risk.
3. **One product domain,** `vidyamesh.in`, is owned and its DNS can be moved to Cloudflare.
4. **English, Tamil and Hindi at launch** (Tamil added by decision 18). Other languages are added as translation files and fonts, with no code change.
5. **The team is the product owner and Claude** (decision 16), one work stream. The plan sizes assume one developer working with AI assistance.
6. **Razorpay** is the first gateway, and each school completes its own merchant onboarding.
7. **Vidyamesh staff do the first few migrations** alongside the school, using the same import wizard the school would use.
8. **No legacy system has to be integrated** in the first year, apart from Tally export and biometric devices.
9. **A chartered accountant and a lawyer are available** for the items marked *(legal review)* before the phase that builds them.

## 5. Questions for the product owner

None of these block batch 0B. Each has a default that I will use until answered.

| # | Question | Why it matters | Default if unanswered |
|---|---|---|---|
| 1 | Who builds this: how many developers, and is it AI-assisted throughout? | Decides whether June 2027 is reachable (see `PLAN.md`) | Plan for one stream, flag the date risk |
| 2 | Are there pilot schools already? Which board, state, and size? | Board and state decide report card, TC, and register formats; state decides Professional Tax and fee regulation | CBSE, English medium, about 1,000 students, Tamil Nadu or Karnataka formats as samples |
| 3 | Which session start is the target: April 2027 or June 2027? | Sets the deadline for Phases 0–3a | June 2027 |
| 4 | Is `vidyamesh.in` registered, and who controls its DNS? | Needed in Phase 1a for subdomains and certificates | Assume yes |
| 5 | Is there a registered company with GSTIN that will sell Vidyamesh? | Needed for SaaS invoices, DLT registration as a platform, and gateway partner onboarding | Assume yes, details added later |
| 6 | Will schools run only on school subdomains, or do early customers want their own domain? | Decides when custom-domain support must be finished | Subdomains first; custom domains built in 1b but offered after go-live |
| 7 | Should the first mobile app be one "Vidyamesh" app for all schools, or branded per school from the start? | A single app is far quicker to publish and maintain | One Vidyamesh app; white-label in Phase 9 |
| 8 | Is the product sold directly, through resellers, or both in the first year? | Decides when the partner role and commission tracking are needed | Direct first; partner portal in Phase 9 |

### Answers received (04/12/2026)

| # | Answer | What it changes |
|---|---|---|
| 1 | The team is the product owner and Claude (AI). | One work stream. The two-stream option in `PLAN.md` is not available, so the first go-live is planned by scope, not by a fixed date (see `PLAN.md`). |
| 2 | No single pilot school; the product must serve Matriculation, State board, CBSE, and most other types. | Nothing is built for one board. Grading, report cards, certificates, and registers are driven by configuration and templates, with presets shipped for CBSE, State board (Tamil Nadu Samacheer Kalvi as the first), Matriculation, and ICSE. |

**Assumption drawn from answer 2, to confirm:** "Matriculation" schools are specific to Tamil Nadu, so the first market is taken to be Tamil Nadu. That makes **Tamil a launch language** alongside English and Hindi, makes the Tamil Nadu formats (TC, admission register, attendance register) the first state formats, puts the state student ID (EMIS number) on the student record, and uses Tamil Nadu rules for Professional Tax and fee regulation as the first state presets. If the first market is another state, only these presets change.

The assumption was confirmed by the product owner (decision 18).

Question 7 was later answered too: one Vidyamesh app for all schools, Android first (decision 27, 05/12/2026). Questions 3 to 6 and 8 keep their defaults.

## 6. Risks

| Risk | Likelihood | Impact | What we do about it |
|---|---|---|---|
| Schedule: 27 developer-weeks to first go-live against a June session | High | High | One work stream (decision 16), so the go-live is planned by scope, not by date; re-estimate from the pace measured in Phase 1a; cut 3a scope before cutting fee quality |
| Fee and accounting rules designed without a real school's data | Medium | High | Get two schools' fee structures and receipts before Phase 4a design; accountant reviews the ledger design in 0B |
| A tenant isolation bug | Low | Very high | Two independent layers (scopes and RLS), architecture tests, isolation tests on every model, a threat model in 0C |
| DLT, WhatsApp, and gateway approvals delay go-live | High | High | Start registrations for pilot schools during Phase 1; the implementation tracker makes the dates visible |
| Scope is very large for the team | High | Medium | Strict phase order; one module to Definition of Done at a time; pilot review before Phases 6–9 |
| Legal position on children's data and Aadhaar is assumed, not confirmed | Medium | High | Compliance register in 0C; legal review before Phase 2 stores student data for a real school |
| A single server fails during school hours | Low | High | Continuous log archiving, tested restore, move the database to a managed service once paying schools justify it |
| App store review delays the mobile release | Medium | Medium | Submit a minimal app early in Phase 3a; the PWA is the fallback |
| Regional-language printing looks wrong | Medium | Medium | Test PDFs in Hindi and one Dravidian script in Phase 1b, before any module depends on it. Done in Phase 1b M2 for Hindi (checked in a test against the embedded font) and a Tamil layout; Tamil amounts in words wait for a native reader (decision 71). |
| Indian parents' numbers change or are shared | High | Medium | Model one login to many guardians; re-verification for dormant accounts (document 07) |

## 7. What is deliberately not being built now

- A dedicated database per tenant (only the path to it is documented)
- Any AI feature
- Native apps written separately from the Vue code
- Kubernetes or multi-region hosting
- Integration with government portals other than file exports in their formats
