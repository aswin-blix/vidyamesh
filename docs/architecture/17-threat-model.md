# 17 – Threat Model

Phase 0 deliverable 17. What could go wrong with security, how likely and how bad it is, and what stops it. Each control names the phase that builds it and the test that proves it.

Updated 05/12/2026 to mark the controls built in Phase 1a and Phase 1b M1–M3 part A, and to match decisions 28, 32–41, 57–60, 65–72.

## 1. What is being protected

| Asset | Why it matters |
|---|---|
| Children's personal data (identity, address, photo, medical, marks, discipline, counselling) | Harm to a child; legal liability for the school; loss of trust in the product |
| Guardians' and staff personal data (mobile, Aadhaar, PAN, bank, salary) | Fraud and privacy harm |
| Money records (demands, receipts, books) | A school's income and its audit |
| The payment path | Direct theft or fee evasion |
| Tenant separation | One school seeing another's data ends the business |
| Credentials and keys (gateway secrets, messaging keys, database, encryption key) | Everything above depends on them |
| Availability at 8–10 am and on fee due dates | Schools cannot work without it |

## 2. Who might attack

| Actor | What they want | Capability |
|---|---|---|
| A user of another school (or a parent of the same school) | Curiosity, or another family's data | A valid login; can call the API directly with changed IDs |
| A dishonest staff member (cashier, clerk) | Take cash and hide it; change marks or attendance | Legitimate access to one role |
| A former staff member or parent | Continued access | Old sessions, tokens, or a known password |
| A stranger who now holds a parent's old mobile number | None intended, or opportunistic | Can receive that number's OTPs |
| An outside attacker | Data to sell, ransom, or fraud | Automated scanning, credential stuffing, phishing |
| A fraudster abusing messaging | Money from SMS pumping | Can trigger OTP requests at scale |
| A compromised dependency or provider | Varies | Code running inside the application |
| A platform insider (Vidyamesh staff, or an AI agent with production access) | Mistake more than malice | Broad access |

## 3. Top risks

Likelihood and impact are Low, Medium, or High before controls. In the Phase column, **built** means the control exists today and the proof names the tests that check it; **open** means it is not built yet. Controls on the server itself (firewall, backups, Cloudflare, deploy script) wait for the first deploy, because hosting is decided after the system runs locally (decision 28).

### R1. Cross-tenant data access
*A user reads or changes another school's records by changing an ID, a header, or a file path.* Likelihood: High (it is the most common flaw in multi-tenant software). Impact: Very high.

| Control | Phase | Proof |
|---|---|---|
| Tenant resolved on the server from host and membership; `X-School` only selects among the user's memberships (decision 38); a tenant ID sent by the client is ignored | 1a, built | Request isolation tests; mobile app header tests |
| Model global scopes; tenant columns filled from the context, never from the caller; route binding returns 404 for other tenants | 1a, built | Model scope and request isolation tests (written by hand per area, not generated per model) |
| PostgreSQL row-level security, forced on every tenant table, with an application role that cannot bypass it; `users` readable only through a policy; devices, tokens and sign-in records closed to the application role (decision 37) | 1a, built | Row-level security and catalog tests (every table the application role can write has a policy) |
| Tenant-aware `exists` and `unique` validation | open | Row-level security already hides other tenants' rows from these checks; a dedicated rule and write-across tests are not written |
| ULIDs in URLs, not sequential IDs | 1a, built | "Never exposes internal numeric IDs" test |
| Files stored under the school's own path, built only by `FileStorage`; download by signed URL after the record's `view` policy | 1b, built | Arch test (only `FileStorage` reaches the bucket); file tests (one school's file never shown to another) |
| Tenant context carried into jobs through the queue payload (decision 33); a tenant job without context fails | 1a, built | Queue and cache isolation tests |
| Architecture tests banning scope removal, raw SQL outside the tenancy database layer, the owner connection in application code, and the platform connection outside its allow-list | 1a, built | Arch suite in CI |
| Tenant-scoped cache keys (`TenantCache`) and WebSocket channels: private channels named `school.{school}.user.{user}`, authorised only for the request's own school and signed-in person (decision 68) | 1a (cache), 1b M2 (channels), built | Cache isolation test; "lets a person listen only to their own channel" test |

### R2. Access within a school beyond one's role
*A subject teacher reads another class's marks; a parent reads another child's fees; a cashier views salaries.* Likelihood: High. Impact: High.

| Control | Phase | Proof |
|---|---|---|
| Every route has a permission and a Policy; a test fails for any route without one | 1a, open | Routes built so far use `can:` or a policy, and each area tests its 403s; the route coverage test is not written |
| Record-level scope rules in Policies (section, subject, own children, own session) | per module | Generated role × endpoint tests from the matrix (not built; document 08, Section 10) |
| Sensitive data behind separate explicit permissions, with view logging | 2 | Tests per sensitive permission. Sensitive custom field values are already left out for people without the entity's sensitive permission and logged as `[hidden]` (decision 64) |
| Effective permissions come only from the active membership plus organization roles, so a teacher acting as a parent loses the teacher's permissions (decision 44) | 1a, built | Permission resolver tests |
| API Resources return only fields the viewer may see (for example masked Aadhaar) | per module | Response-shape tests per role. Documents print Aadhaar only through `mask_aadhaar` (built, 1b M2) |
| Unpublished results and withheld report cards are filtered in the query, not in the screen | 5 | Publish-date tests |

### R3. Parent account takeover
*Someone other than the guardian logs in: a recycled or shared number, a SIM swap, a guessed OTP, or a phone left unlocked.* Likelihood: Medium. Impact: High (a child's school, class, photo, bus route, and address).

| Control | Phase | Proof |
|---|---|---|
| OTP: six digits, five minutes, five attempts, single use, stored hashed | 1a, built | OTP tests |
| Rate limits per number, IP, and school, plus a 30-second resend wait | 1a, built | OTP rate-limit tests |
| Re-verification for dormant, changed, or failing numbers; link suspended after three failures | 2 (moved from 3a: it needs student records, decision 41) | Re-verification tests |
| School-side number change ends the old number's access at once | 2 | Test |
| New-device login notifies the guardian on their other devices and by message | 3a, open | Test |
| Device list and remote sign-out; a session works only on its own address and while its device row is active (decision 39) | 1a, built | Device tests; "treats a session cookie that turns up at another address as stolen" test |
| Least data in the parent app: no full address of other guardians, no Aadhaar, bus location only with consent and only during a trip | 3a, 7 | Response-shape tests |
| Custody-restricted guardians have no portal access to that child | 2 | Test |

### R4. Staff and admin account takeover
*Credential stuffing, phishing, or a shared password gives an attacker an admin or accountant login.* Likelihood: Medium. Impact: Very high.

| Control | Phase | Proof |
|---|---|---|
| Argon2id hashing; at least 10 characters; common-password check; no password built from the person's own mobile, email or name | 1a, built | Password tests |
| Lockout after five wrong passwords or codes, per login; 30 sign-in requests a minute per IP address | 1a, built | Lockout tests |
| 2FA (TOTP, decision 36) mandatory for platform roles, which cannot turn it off; schools can require it per role (`requires_two_factor`); recommended prompts for admins and accountants | 1a, built (prompts open) | Two-step sign-in and permission tests; browser journey |
| Staff set their own password by invitation; nobody at the school knows it | 2 (moved from 1a with staff records, decision 41) | — |
| Password reset ends all sessions and tokens; a password change ends all other sessions | 1a, built | Password tests |
| Sensitive actions (role changes, gateway keys, bank details, bulk export) ask for the password or 2FA again | 1b, open | Built for turning 2FA on or off, new recovery codes, password change, and adding or changing a bank account (decision 79, `PasswordConfirmation`); role changes, gateway keys and exports still to do |
| Sessions: HttpOnly, Secure in production, SameSite=Lax, host-only, encrypted cookies; idle timeout 2 hours for staff and 30 days for parents | 1a, built | Session cookie and idle-timeout tests (the Secure flag is an environment setting, checked at the first deploy) |
| Staff leaving: ending the membership ends access at once | 1a, built for access; 2 for staff records | "Loses access to a school at once when the membership ends" test |

### R5. Fraud by an insider at the school
*A cashier takes cash and cancels or never issues the receipt; a clerk grants a friend a concession; a teacher changes marks or attendance after the fact.* Likelihood: Medium. Impact: High.

| Control | Phase | Proof |
|---|---|---|
| Receipts are numbered without gaps and can only be cancelled, with approval and a reason | 1b (number series engine, built), 4a (receipts) | Number series tests (a database trigger refuses a counter that moves backward, decision 55); cancel workflow test in 4a |
| Maker-checker on cancellations, refunds, concessions, waivers, write-offs, vouchers; no self-approval; a record changed after the request is not approved (decision 63) | 1b engine, built; 4a workflows | Approval workflow tests |
| Day-end closing with counted cash and recorded differences; closed sessions cannot reopen | 4a | Test |
| Posted journal entries and allocations cannot be updated or deleted, even by the application | 4a | Database permission test |
| Nightly reconciliation of books against the student ledger | 4a | Check job tests |
| Every receipt is sent to the parent directly, so a receipt never issued is noticed | 4a | — |
| Issued documents are never edited, only cancelled with a reason; the verification page then shows them as cancelled (decision 71) | 1b, built | Document tests |
| Attendance lock; marks lock; edits only by approval; all edits audit-logged with old and new values | 3a, 5 | Tests |
| Reports for the Principal: cancelled receipts, concessions granted, edits after lock, cash differences | 4a | — |
| Audit log is append-only for the application and platform roles (decision 57) | 1b, built | Audit log tests ("never lets the application change or remove an entry"); sign-in records likewise |

### R6. Payment tampering
*A parent or attacker fakes a success, changes the amount, replays a webhook, or exploits a race to settle fees without paying.* Likelihood: Medium. Impact: High.

| Control | Phase | Proof |
|---|---|---|
| The amount is computed on the server from the demands; the client never sends an amount that is trusted | 4a | Test |
| Only a signed webhook or a server-to-server status check marks a payment successful; the browser result is ignored | 4a | Test |
| Webhook signature verified with that account's secret; event ID de-duplicated; raw event stored | 4a | Duplicate and forged webhook tests |
| The captured amount is compared with the order amount; a mismatch is not allocated and is flagged | 4a | Test |
| Idempotency key on payment creation; row locks during allocation | 4a | Concurrency tests |
| Pay-by-link tokens are signed, single-purpose, expiring, and reveal little before a date-of-birth check | 4a | Test |
| Daily comparison of orders with the gateway and of settlements with the bank | 4a | Reconciliation tests |
| Gateway keys encrypted, write-only in the API, and changes need re-authentication and are audit-logged | 4a | Test |

### R7. Bulk extraction of personal data
*A logged-in user, a compromised account, or a scraper pulls the whole student list with contacts.* Likelihood: Medium. Impact: Very high.

| Control | Phase | Proof |
|---|---|---|
| Personal-data export is a separate permission; every export logged with filter and row count; export files expire in 24 hours | 1b (M4 exports), open | Test |
| Page size caps and rate limits on list endpoints; unusual volumes alert the school admin and the platform | 1b, partly built | Every list built so far caps its page size at 100 rows; rate limits on lists and volume alerts are open |
| Lists show masked mobile numbers to roles that do not need to call parents | 2 | Response-shape tests |
| No endpoint returns all guardians' contacts to a parent or a teacher outside their sections | 2 | Role tests |
| Backups and exports encrypted; access to backups limited and logged | first deploy (decision 28) | Runbook |
| Tenant export for a leaving school needs two approvals (school admin and platform) | 1b, open | Test |

### R8. Messaging abuse
*An attacker triggers thousands of OTPs to premium numbers, or a compromised school account sends spam or phishing to all parents.* Likelihood: Medium. Impact: Medium (cost, sender reputation, blocked templates).

| Control | Phase | Proof |
|---|---|---|
| OTP sent only to numbers with a membership on that site; never on the admin host; Indian mobile numbers only | 1a, built | OTP tests |
| OTP limits per number, IP, and school; a daily cap per school, reported to the error log when reached; CAPTCHA after repeated requests | 1a, built (CAPTCHA and a direct alert to the platform team open) | OTP tests |
| Paid messages draw from a prepaid wallet per school and channel, which bounds any loss; with too little credit the channel is skipped (decision 65). Sign-in messages are paid by the platform, not the school (decision 66) | 1b, built | Messaging pipeline tests |
| Only approved templates on paid channels; free-text bulk messages limited to in-app and push | 1b, built for templates; free text comes with circulars (3a) | "Sends nothing on a paid channel until the school's template is approved" test |
| Delivery jobs are rate-limited per channel; the same message about the same record is not sent twice to a person within 10 minutes | 1b, built | Messaging pipeline tests |
| Bulk send above a size needs a second confirmation and shows the cost first | 3a | Test |
| Emergency broadcast is a separate permission | 3a | Test |

### R9. Web and API attacks
*Injection, cross-site scripting through names or circulars, request forgery, malicious uploads, or a template that runs code.* Likelihood: Medium. Impact: High.

| Control | Phase | Proof |
|---|---|---|
| Parameterised queries only; raw SQL banned outside the tenancy database layer | 1a, built | Arch test |
| Output escaped by default in Vue; rich text (circulars, homework) sanitised on the server with an allow-list | 1a (escaping), built; 3a (rich text) | XSS tests in 3a |
| CSRF protection for cookie sessions (Sanctum); SameSite=Lax cookies | 1a, built | Session cookie test; a dedicated CSRF test is not written |
| Content Security Policy, HSTS, no-sniff, frame-ancestors | open | No security headers are sent yet; to be added and checked in CI before the first deploy |
| Uploads: category allow-list judged by the stored bytes (`finfo`), the real stored size, and the name's extension; virus scan through `VirusScanner` (ClamAV; the `skip` driver refused outside `local` and `testing`, decision 59); only the uploader can open a file until it is clean; infected files removed; private bucket, served by signed URL with download headers; thumbnails re-encoded without camera data, pictures over 40 megapixels not decoded (decision 60) | 1b, built | File tests |
| School-edited document templates run in Twig's sandbox: only `if`, `for`, `set` and listed filters, no functions, no object access, autoescaping, templates over 200 KB refused (decision 69). Gotenberg's Chromium runs with JavaScript off and may load only its own local files, so a template cannot reach other services; images are put into the page as data (decision 71). Isolating the Gotenberg container on the server's network comes with the first deploy | 1b, built | Document sandbox test; Gotenberg flags in `compose.yaml` and CI |
| Excel exports escape cells that begin with a formula character | 1b (M4 exports), open | Test |
| Mass assignment blocked; tenant columns never fillable, filled from the context | 1a, built | Model scope test ("fills the tenant columns from the context and ignores what the caller passes") |
| Server-side request forgery: the server fetches only allow-listed hosts | 1b, partly built | The server calls only configured services (FCM, Gotenberg, the bucket, clamd); custom domains are checked by DNS lookup, never by fetching them. A general allow-list is added with the first feature that fetches an outside address |

### R10. Secrets, servers, and supply chain
*A leaked key, an unpatched server, or a malicious package.* Likelihood: Medium. Impact: Very high.

| Control | Phase | Proof |
|---|---|---|
| Secrets only in the server's environment; none in the repository; secret scanning in CI | 1a, partly built | `.env` is not committed; secret scanning in CI is open |
| Separate database roles: owner for migrations only (decision 34), application role that cannot change the schema or bypass row-level security, platform role for the console and identity store (decisions 32, 37); the `migrations` table closed to both (decision 48) | 1a, built | Row-level security and catalog tests |
| Sensitive columns encrypted with a key held outside the database; a documented key-rotation procedure | 2 | Runbook. The 2FA secret is already encrypted at rest (test) |
| Only ports 80 and 443 open; SSH by key from known addresses; database and Redis not reachable from outside | first deploy (decision 28) | Scan |
| Automatic OS security updates; weekly image rebuilds; dependency audit in CI with a rule that a high-severity finding blocks release | 1a, partly built | `composer audit` and `npm audit --omit=dev` fail the CI build; OS updates and image rebuilds wait for the first deploy |
| Lock files committed; new dependencies need a `DECISIONS.md` entry | 1a, built | — |
| Encrypted, tested backups; restore drill monthly | first deploy (decision 28) | Drill record |
| Error reports and logs contain IDs, never personal data, passwords, OTPs, or tokens | 1a, partly built | Sign-in records never hold the password or code; logged mobile numbers are masked; every log line carries the request ID. A log scrubbing test is not written |

### R11. Platform insider or operator error
*A Vidyamesh support person browses a school's data; a production command is run against the wrong tenant; an AI coding agent runs a destructive command.* Likelihood: Medium. Impact: High.

| Control | Phase | Proof |
|---|---|---|
| No platform role reads school data except through impersonation with a reason and a time limit, visible to the school | 1b, built | The console shows only organizations, schools and domains; platform scope cannot reach tenant rows through the tenant connection (row-level security test). Support sessions need a reason and 15 to 60 minutes, and the school lists its own (decision 76, `ImpersonationTest`) |
| Impersonation cannot move money, approve, export, or see unmasked identifiers | 1b, built for what exists | Test: approving, rejecting and sensitive custom fields are refused during a session, and permissions marked `'impersonation' => false` are not held (decision 76). Money, exports and unmasked identifiers do not exist yet; their modules mark their permissions so when built |
| The cross-tenant platform connection is usable only from `app/Platform/Console`, `app/Platform/Identity/Store`, `DomainResolver` and `SchoolFanOut` (decisions 32, 37) | 1a, built | Arch test |
| Every console change is written to the platform audit log with old and new values; an organization's status change needs a reason (decision 72) | 1b, built | Console tests |
| Production data is never copied to local or staging; staging uses seeded data; the demo seeder refuses to run in production | 1a, built (seeder guard) | Policy; demo seeder test |
| Destructive production operations (tenant deletion, bulk fixes) are scripted, reviewed, dry-run first, and logged | 1b, open | Runbook |
| AI agents work in local and CI environments only; they hold no production credentials | 1a | Policy |
| Migrations are backward compatible for one release, and a backup is confirmed before each production migration | first deploy (decision 28) | Deploy script |

### R12. Loss of availability
*The single server fails, a bulk job starves the API, or a flood of requests arrives.* Likelihood: Medium. Impact: High at 8–10 am.

| Control | Phase | Proof |
|---|---|---|
| Memory limits per container; separate queues; PDF service isolated | first deploy (decision 28) | Load test. Gotenberg already runs as its own container |
| Cloudflare in front; rate limits per IP, user, and tenant | 1a, partly built | Built: sign-in (30 a minute per IP), uploads (120 a minute per user), document verification (20 a minute per IP), template preview (30 a minute per user), message delivery per channel. Cloudflare waits for the first deploy; general per-tenant API limits are open |
| Offline attendance marking with later sync | 3a | Offline tests |
| Continuous log archiving and a rehearsed rebuild | first deploy (decision 28) | Restore drill |
| Clear signals for moving to the Standard profile (document 13) | — | Monitoring |
| Status page and an incident runbook with who tells schools what | 1b, open | Runbook |

## 4. Risks accepted for now

| Risk | Why accepted | Revisit when |
|---|---|---|
| No automatic failover on the Lite profile | Cost; recovery within hours is rehearsed | The first school asks for an uptime commitment |
| OTP as the only factor for parents | Usability for parents matters more; re-verification and least-data limit the harm | Parent accounts gain payment mandates or wallets |
| No formal penetration test before the pilot | Cost; the automated suites cover the main classes | Before the tenth school, or before any school above 3,000 students |
| No security certification (ISO 27001, SOC 2) | Cost and time | Large trusts ask for it in procurement |

## 5. Security work that recurs

| Activity | How often |
|---|---|
| Isolation, role, and architecture suites | Every push |
| Dependency and secret scans | Every push |
| Restore drill | Monthly |
| Review of platform impersonation and export logs | Monthly |
| Access review of who holds production and provider credentials | Quarterly |
| Key and secret rotation | Yearly, and at once on any suspicion |
| Threat model review | At the start of each phase, and after any incident |
| External penetration test | Before the tenth school, then yearly |
