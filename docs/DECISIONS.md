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
| 8 | 04/12/2026 | Lite hosting profile on one VPS; DigitalOcean Bangalore as the default provider | Low cost, Indian region, managed services available for growth without changing provider | default |
| 9 | 04/12/2026 | Capacitor apps ship with the first go-live, not in the last phase | Indian parents expect a Play Store app; iOS limits PWA push and background sync | default |
| 10 | 04/12/2026 | One repository with `backend/`, `frontend/`, `infra/` | API changes and the screens that use them land in the same commit | default |
| 11 | 04/12/2026 | Tenant settings for RLS are set per database session at the start of each request and job, and reset at the end; not `SET LOCAL` inside a wrapping transaction. PgBouncer, if ever added, runs in session mode. | Wrapping every request in one transaction holds locks for the whole request and changes error handling; PHP-FPM opens a fresh connection per request, so session settings cannot leak | default |
| 12 | 04/12/2026 | The web app and the API are served from the same host for each school; session cookies are host-only | No CORS, and one school's site can never read another's session cookie. Moving between school domains uses a one-time handoff token. | default |
| 13 | 04/12/2026 | Roles are stored with `spatie/laravel-permission`, with the "team" being an `access_scopes` row (platform, organization, or school). A resolver combines a user's roles along the scope chain. | Spatie supports only one team at a time, but organization and platform roles must also apply inside a school | default |
| 14 | 04/12/2026 | Custom domains get certificates from Caddy on-demand TLS, checked against the verified `domains` table | Free, automatic, and needs no per-domain manual work | default |
| 15 | 04/12/2026 | Phase 0 is delivered in three review batches (0A, 0B, 0C) | The ERD and permission matrix depend on the tenancy and identity decisions in 0A | default |
