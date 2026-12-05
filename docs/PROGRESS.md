# Progress

_Last updated: 05/12/2026_

## Current phase
**Phase 1a – Foundation.** M1 (repository and pipeline) and M2 (tenancy core) are done locally. Next is M3, identity and login.

## Done
- **Phase 0** approved on 05/12/2026, merged to `main`, tagged `phase-0-approved`.
- **Phase 1a M1:** one Laravel 13 project with the Vue 3 app in `resources/js`; local services in Docker; health endpoint and status page; Pint, Larastan, Pest, ESLint, bundle-size budget; CI workflow; Sentry installed (off).
- **Phase 1a M2 – tenancy core:**
  - Three database roles and one connection each: `tenant` (cannot bypass row-level security), `platform` (console only), `owner` (migrations only)
  - `organizations`, `schools`, `domains`, `access_scopes` tables
  - `TenantSchema::tenantTable()` and `platformTable()`; forced row-level security on every tenant table
  - Tenant context from the request host; `BelongsToSchool` and `BelongsToOrganization` traits
  - Organization lifecycle: pending and deleted are hidden, suspended is read-only
  - Context carried into queued jobs; scheduled fan-out per school; tenant-prefixed cache
  - Platform Console actions to create organizations and schools
  - `GET /api/v1/workspace`: the school's name and branding for the sign-in page

## Test results (05/12/2026, local)
- Pest: 60 passed (227 assertions), of which 52 are isolation and architecture tests. Pint: passed. Larastan level 8: no errors. ESLint: no errors.
- Checked by hand on the running server: two schools each answer on their own address, the admin address opens platform scope, an unknown address gives 404.

## What building M2 found
- Row-level security alone allowed organization scope to save a row pairing its own organization with another organization's school. Fixed with a composite foreign key on every school-scoped table; a test covers it.
- Failed jobs were configured to be stored in SQLite, a leftover of the framework default. Fixed.
- A job dispatched as the return value of a closure is sent after the context has ended, and then refuses to run. Documented in `CLAUDE.md`.

## Next
1. M3 – Identity and login: users, memberships, password and OTP login, 2FA, the membership check on each request, `X-School` for mobile, cross-domain handoff
2. M4 – Roles and permissions
3. M5 – App shell and component library

## Waiting on the product owner
- Hosting provider (decided after the system runs locally; decision 28). Until then there is no deployed server, deploy pipeline, or backup drill.
- A GitHub repository, so the CI workflow can run.
- D-U-N-S number application (lead time for the app stores).
- Before the phases that need them: data protection lawyer (Phase 2), chartered accountant (Phase 4a), sample files from schools, native Tamil and Hindi reviewers.
- Deferred: accounting basis, messaging provider, pricing and plan limits.

## Known gaps
- Until M3 there are no users: a request is tied to a school by its address only, and nothing checks who is asking. No tenant data is exposed beyond the school's public name and branding.
- Storage paths and WebSocket channels are not tenant-scoped yet; neither exists until Phase 1b.
- The per-model API isolation tests need a real module; today two test-only tables stand in for one.
- Locally the owner role is a PostgreSQL superuser (the Docker default). Production should use a non-superuser owner; this is to be set in the hosting scripts.
- If the database connection drops and reconnects in the middle of a request, the tenant settings are lost and the rest of that request sees no rows. It fails closed, but it is not handled gracefully.
- The CI workflow has not run on GitHub yet.
- No frontend unit tests yet; there is no frontend logic worth testing until M5.
- Larastan does not analyse the `config/` folder; `config/auth.php` still names a `User` model that arrives in M3.
- Tamil and Hindi text is unreviewed.
- No local S3-compatible store yet (needed in Phase 1b).
- Gaps carried from Phase 0: Mermaid diagrams unrendered; compliance register and accounting rules unreviewed; estimates unverified.
