# Progress

_Last updated: 05/12/2026_

## Current phase
**Phase 1a – Foundation.** Milestone M1 (repository and delivery pipeline) is done locally, except the server deploy, which waits for the hosting decision. Next is M2, the tenancy core.

## Done
- **Phase 0** approved on 05/12/2026, merged to `main`, tagged `phase-0-approved`.
- **Phase 1a M1** on branch `phase-1a/foundation`:
  - One Laravel 13 project at the repository root with the Vue 3 app in `resources/js` (decision 30)
  - Local services in Docker: PostgreSQL 16, Redis 7, Gotenberg, Mailpit
  - Health endpoint `GET /api/v1/health` (database and Redis), and a status page in English, Tamil, and Hindi
  - Pint, Larastan (level 8), Pest with first architecture rules, ESLint, bundle-size budget
  - GitHub Actions workflow for all of the above
  - Sentry installed, off until a DSN is set

## Test results (05/12/2026, local)
- Pest: 8 passed (22 assertions). Pint: passed. Larastan: no errors.
- ESLint: no errors. Build: passed. Initial JavaScript 55.8 KB gzip (budget 250 KB).
- `composer audit` and `npm audit`: no known vulnerabilities.
- Status page opened in a browser and switched to Tamil.

## Next
1. M2 – Tenancy core: `organizations`, `schools`, `domains`, `access_scopes`; tenant context; `tenantTable()` helper with RLS; database roles; isolation tests
2. M3 – Identity and login
3. M4 – Roles and permissions
4. M5 – App shell and component library

## Waiting on the product owner
- Hosting provider (decided after the system runs locally; decision 28). Until then there is no deployed server, deploy pipeline, or backup drill.
- A GitHub repository, so the CI workflow can run.
- D-U-N-S number application (lead time for the app stores).
- Before the phases that need them: data protection lawyer (Phase 2), chartered accountant (Phase 4a), sample files from schools, native Tamil and Hindi reviewers.
- Deferred: accounting basis, messaging provider, pricing and plan limits.

## Known gaps
- The CI workflow has not run on GitHub yet.
- No frontend unit tests yet; there is no frontend logic worth testing until M5.
- Larastan does not analyse the `config/` folder (framework-generated files).
- `config/auth.php` still names `App\Models\User`, which does not exist until M3 builds identity.
- Tamil and Hindi text on the status page is unreviewed.
- No local S3-compatible store yet (needed in Phase 1b).
- Gaps carried from Phase 0: Mermaid diagrams unrendered; compliance register and accounting rules unreviewed; estimates unverified.
