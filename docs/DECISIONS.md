# Decisions

Each entry records what was decided, why, and its status. Status is one of: **confirmed** (by the product owner), **default** (chosen by the architect, unconfirmed), **deferred**, or **superseded**.

| # | Date | Decision | Reason | Status |
|---|---|---|---|---|
| 1 | 04/12/2026 | PostgreSQL 16+ instead of MySQL | Row-level security enforces tenant isolation in the database, at the same hosting cost | confirmed |
| 2 | 04/12/2026 | Full double-entry accounting | Product owner wants auditor-ready books, not a light income and expense ledger | confirmed |
| 3 | 04/12/2026 | Fastest path to a live school: foundation → people → fee collection → attendance and messaging → the rest | Schools will not switch software unless they can collect fees on day one | confirmed |
| 4 | 04/12/2026 | Accounting split into 4a (journal and automatic postings, with fees) and 4b (vouchers, statements, closing) | Keeps the books correct from the first receipt without delaying go-live | default |
| 5 | 04/12/2026 | Accrual or cash basis is a per-legal-entity setting; posting rules written for both | Product owner will decide later with the auditor | deferred |
| 6 | 04/12/2026 | Messaging built against adapters with a fake driver; provider chosen later | Product owner will decide later | deferred |
| 7 | 04/12/2026 | Plans, prices, and limits are editable data with sample plans seeded | Product owner will decide pricing later | deferred |
| 8 | 04/12/2026 | Lite hosting profile on one VPS; DigitalOcean Bangalore as the default provider | Low cost, Indian region, managed services available for growth without changing provider | superseded by 28 |
| 9 | 04/12/2026 | Capacitor apps ship with the first go-live, not in the last phase | Indian parents expect a Play Store app; iOS limits PWA push and background sync | default |
| 10 | 04/12/2026 | One repository with `backend/`, `frontend/`, `infra/` | API changes and the screens that use them land in the same commit | default |
| 11 | 04/12/2026 | Tenant settings for RLS are set per database session at the start of each request and job, and reset at the end; not `SET LOCAL` inside a wrapping transaction. PgBouncer, if ever added, runs in session mode. | Wrapping every request in one transaction holds locks for the whole request and changes error handling; PHP-FPM opens a fresh connection per request, so session settings cannot leak | default |
| 12 | 04/12/2026 | The web app and the API are served from the same host for each school; session cookies are host-only | No CORS, and one school's site can never read another's session cookie. Moving between school domains uses a one-time handoff token. | default |
| 13 | 04/12/2026 | Roles are stored with `spatie/laravel-permission`, with the "team" being an `access_scopes` row (platform, organization, or school). A resolver combines a user's roles along the scope chain. | Spatie supports only one team at a time, but organization and platform roles must also apply inside a school | default |
| 14 | 04/12/2026 | Custom domains get certificates from Caddy on-demand TLS, checked against the verified `domains` table | Free, automatic, and needs no per-domain manual work | default |
| 15 | 04/12/2026 | Phase 0 is delivered in three review batches (0A, 0B, 0C) | The ERD and permission matrix depend on the tenancy and identity decisions in 0A | default |
| 16 | 04/12/2026 | The team is the product owner and Claude (AI); one work stream | Stated by the product owner | confirmed |
| 17 | 04/12/2026 | Board-neutral design: grading, report cards, certificates, and registers are configuration and templates, with presets for CBSE, State board, Matriculation, and ICSE | Product owner wants most school types served, not one board | confirmed |
| 18 | 04/12/2026 | First market assumed to be Tamil Nadu; Tamil is a launch language with English and Hindi; Tamil Nadu formats are the first state presets | "Matriculation" schools are specific to Tamil Nadu; confirmed by the product owner | confirmed |
| 19 | 04/12/2026 | Custom field values are stored in a `custom_fields` JSON column on each entity, not in a separate values table | No join on every list; imports and filters treat them like columns | default |
| 20 | 04/12/2026 | One payment belongs to one legal entity; a counter visit covering two entities creates two payments and two receipts | Each entity has its own receipt series, bank account, and books | default |
| 21 | 04/12/2026 | Income accrues on the first day of the period a demand covers; payments allocated before that date sit in "Fees Received in Advance" | Matches income to the period it is earned in; to be confirmed by the accountant | default, needs accountant review |
| 22 | 04/12/2026 | `fee_demands` caches `paid_amount` and `adjusted_amount`, updated in the same transaction as their child rows and checked nightly | Fast outstanding and defaulter lists; the one deliberate cached total in fees | default |
| 23 | 04/12/2026 | Full attendance rows (one per student per session) in monthly partitions, not absentees only | Reports stay simple and correct; partitions keep the size manageable | default |
| 24 | 04/12/2026 | Large append-heavy tables are partitioned by month from their first migration | Adding partitioning later to a large table is slow and risky | default |
| 25 | 04/12/2026 | School-editable document templates use a sandboxed template language, not Blade or PHP | Schools edit templates; they must not be able to run code | default |
| 26 | 05/12/2026 | Front end is JavaScript with JSDoc, not TypeScript | Product owner left the choice to the architect. The spec's Vue Options API style has weaker TypeScript support, and JavaScript keeps the code readable for the product owner. API payload shapes are documented with JSDoc and checked by ESLint. | confirmed (delegated) |
| 27 | 05/12/2026 | One Vidyamesh mobile app for all schools (Capacitor), Android first | Confirmed by the product owner | confirmed |
| 28 | 05/12/2026 | Hosting provider is decided after the system runs locally as expected. Phase 1a is built and verified on local Docker; the server, deploy pipeline, and restore drill move to a later "first deploy" task. Lite profile on DigitalOcean Bangalore remains the proposal. | Product owner's decision | deferred |
| 29 | 05/12/2026 | Phase 0 approved; remaining defaults in `architecture/19-open-decisions.md` Section 1 stand | Product owner replied to the approval request with answers to the three costly defaults and "continue" | confirmed |
