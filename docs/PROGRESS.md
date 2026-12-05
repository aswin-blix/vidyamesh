# Progress

_Last updated: 05/12/2026_

## Current phase
**Phase 1a – Foundation.** M1 (repository and pipeline), M2 (tenancy core) and M3 (identity and login) are done locally. Next is M4, roles and permissions.

## Done
- **Phase 0** approved on 05/12/2026, merged to `main`, tagged `phase-0-approved`.
- **Phase 1a M1:** one Laravel 13 project with the Vue 3 app in `resources/js`; local services in Docker; health endpoint and status page; Pint, Larastan, Pest, ESLint, bundle-size budget; CI workflow; Sentry installed (off).
- **Phase 1a M2 – tenancy core:**
  - Three database roles and one connection each: `tenant` (cannot bypass row-level security), `platform` (console and identity store only), `owner` (migrations only)
  - `organizations`, `schools`, `domains`, `access_scopes` tables; forced row-level security on every tenant table
  - Tenant context from the request host; carried into queued jobs; tenant-prefixed cache
  - Organization lifecycle: pending and deleted are hidden, suspended is read-only
- **Phase 1a M3 – identity and login:**
  - Global `users` (the application role sees only public columns of people in its organization), `memberships`, `user_devices`, `personal_access_tokens`, and `login_events` (partitioned by month, cannot be changed or deleted)
  - Password sign-in (Argon2id, common-password and personal-detail checks), lockout after 5 failures for 15 minutes with an email to the person, password reset by link
  - One-time code sign-in by SMS with every limit from document 07: per number, per IP, per school per day, resend wait, attempts per code
  - Two-step sign-in (TOTP) with recovery codes and replay protection; required for the platform team
  - Membership check on every request, idle timeouts (staff 2 hours, parents 30 days), device list with sign-out per device or all others
  - Same-address switcher and cross-address handoff (single-use ticket, 30 seconds, bound to host and IP)
  - Mobile API: token per device, 90 days, renewed on use, school chosen with `X-School`
  - Web screens: sign-in (password, one-time code, two-step), forgot and reset password, handoff landing, and a plain home page (memberships, switcher, two-step setup, devices, sign out) until the M5 shell replaces it (decision 42)
  - Demo seeder: two trusts, three schools, five people (README)

## Test results (05/12/2026, local)
- Pest: 150 passed (673 assertions). Larastan level 8: no errors. Pint: passed. ESLint: no errors. Initial JavaScript 81.4 KB gzip (budget 250 KB). `composer audit` and `npm audit`: no advisories.
- Checked by hand in a real browser on the running server, with the demo data:
  - Priya signs in by password at Chennai, sees both schools, and moves to Madurai with **Open**; both sessions show in her device list
  - Ramesh signs in at Chennai with a one-time code (read from the log)
  - Priya's reset email arrives in Mailpit; the link refuses "password123" and accepts a strong password
  - Meena signs in at the admin address, turns on two-step sign-in, signs out, and signs back in with a recovery code
  - Lakshmi signs in at the trust address (organization membership)

## What building M3 found
- Organization administrators were invisible to their own schools: the `users` policy reads memberships, and the memberships policy hid organization-level rows from school scope. Fixed by widening the memberships read policy; a test covers it.
- Session tests had been passing on leftover state: the JSON test client sends no cookies unless asked. The `Browser` test helper now keeps a real cookie jar, and several tests were corrected.
- The password strength rule missed single words of the person's name. Fixed.
- The sign-in reply listed only memberships at the current address while `GET /me` listed all of them, so the school switcher was empty right after signing in. Both now return the same; a test compares them.
- The home page threw an error for a moment during sign-out. Fixed.
- With no SMS provider, sign-in codes were written to the log whenever debug mode was on, which can be left on by mistake on a server. Now only in the `local` environment.

## Next
1. M4 – Roles and permissions (including schools requiring two-step sign-in for chosen roles)
2. M5 – App shell and component library (replaces the interim home page)

## Waiting on the product owner
- Hosting provider (decided after the system runs locally; decision 28). Until then there is no deployed server, deploy pipeline, or backup drill.
- A GitHub repository, so the CI workflow can run.
- D-U-N-S number application (lead time for the app stores).
- Before the phases that need them: data protection lawyer (Phase 2), chartered accountant (Phase 4a), sample files from schools, native Tamil and Hindi reviewers.
- Deferred: accounting basis, messaging provider, pricing and plan limits.

## Known gaps
- Not in M3 (decision 41): staff invitations (Phase 2), re-verification of dormant numbers (Phase 2), impersonation (Phase 1b).
- Schools cannot yet require two-step sign-in for chosen roles; that needs roles (M4). Only the platform team is required to use it.
- No SMS is sent; codes go to the log (decision 40). Reset emails are really sent (Mailpit locally).
- Two-step setup shows the key as text and an `otpauth:` link, not a QR code. A QR code needs a small library and a decision entry.
- Tamil and Hindi have no text yet for the sign-in screens; they show English. All Tamil and Hindi text is unreviewed.
- `GET /me` has no permissions, branding or feature flags yet (M4 and M5).
- Signing out ends only the session on that address; the other schools' sessions stay until signed out from the device list. This matches document 07.
- Storage paths and WebSocket channels are not tenant-scoped yet; neither exists until Phase 1b.
- The per-model API isolation tests need a real module; today two test-only tables stand in for one.
- Locally the owner role is a PostgreSQL superuser (the Docker default). Production should use a non-superuser owner.
- If the database connection drops and reconnects in the middle of a request, the tenant settings are lost and the rest of that request sees no rows. It fails closed, but it is not handled gracefully.
- The CI workflow has not run on GitHub yet.
- No frontend unit tests yet; the sign-in screens were checked by hand in a browser, not by automated browser tests.
- No local S3-compatible store yet (needed in Phase 1b).
- Gaps carried from Phase 0: Mermaid diagrams unrendered; compliance register and accounting rules unreviewed; estimates unverified.
