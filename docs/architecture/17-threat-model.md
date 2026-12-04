# 17 – Threat Model

Phase 0 deliverable 17. What could go wrong with security, how likely and how bad it is, and what stops it. Each control names the phase that builds it and the test that proves it.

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

Likelihood and impact are Low, Medium, or High before controls.

### R1. Cross-tenant data access
*A user reads or changes another school's records by changing an ID, a header, or a file path.* Likelihood: High (it is the most common flaw in multi-tenant software). Impact: Very high.

| Control | Phase | Proof |
|---|---|---|
| Tenant resolved on the server from host and membership; `X-School` only selects among the user's memberships | 1a | Header test |
| Model global scopes; route binding returns 404 for other tenants | 1a | Generated per-model isolation tests |
| PostgreSQL row-level security with a non-bypassing application role | 1a | No-context and catalog tests |
| Tenant-aware `exists` and `unique` validation | 1a | Write-across tests |
| ULIDs in URLs, not sequential IDs | 1a | — |
| Tenant-prefixed storage paths built by the storage service; signed URLs after a policy check | 1b | Storage tests |
| Tenant context carried into jobs; a job without context fails | 1a | Job tests |
| Architecture tests banning scope bypass and raw queries | 1a | Arch suite in CI |
| Tenant-scoped cache keys and WebSocket channels | 1a | Channel and cache tests |

### R2. Access within a school beyond one's role
*A subject teacher reads another class's marks; a parent reads another child's fees; a cashier views salaries.* Likelihood: High. Impact: High.

| Control | Phase | Proof |
|---|---|---|
| Every route has a permission and a Policy; a test fails for any route without one | 1a | Route coverage test |
| Record-level scope rules in Policies (section, subject, own children, own session) | per module | Generated role × endpoint tests from the matrix |
| Sensitive data behind separate explicit permissions, with view logging | 2 | Tests per sensitive permission |
| API Resources return only fields the viewer may see (for example masked Aadhaar) | per module | Response-shape tests per role |
| Unpublished results and withheld report cards are filtered in the query, not in the screen | 5 | Publish-date tests |

### R3. Parent account takeover
*Someone other than the guardian logs in: a recycled or shared number, a SIM swap, a guessed OTP, or a phone left unlocked.* Likelihood: Medium. Impact: High (a child's school, class, photo, bus route, and address).

| Control | Phase | Proof |
|---|---|---|
| OTP: six digits, five minutes, five attempts, single use, stored hashed | 1a | OTP tests |
| Rate limits per number, IP, and tenant | 1a | Rate-limit tests |
| Re-verification for dormant, changed, or failing numbers; link suspended after three failures | 3a | Re-verification tests |
| School-side number change ends the old number's access at once | 2 | Test |
| New-device login notifies the guardian on their other devices and by message | 3a | Test |
| Device list and remote sign-out | 1a | Test |
| Least data in the parent app: no full address of other guardians, no Aadhaar, bus location only with consent and only during a trip | 3a, 7 | Response-shape tests |
| Custody-restricted guardians have no portal access to that child | 2 | Test |

### R4. Staff and admin account takeover
*Credential stuffing, phishing, or a shared password gives an attacker an admin or accountant login.* Likelihood: Medium. Impact: Very high.

| Control | Phase | Proof |
|---|---|---|
| Argon2id hashing; minimum length; common-password check | 1a | Test |
| Lockout and rate limits on login | 1a | Test |
| 2FA mandatory for platform roles; schools can require it per role; recommended prompts for admins and accountants | 1a | Test |
| Staff set their own password by invitation; nobody at the school knows it | 1a | — |
| Password reset ends all other sessions and tokens | 1a | Test |
| Sensitive actions (role changes, gateway keys, bank details, bulk export) ask for the password or 2FA again | 1b | Test |
| Sessions: HttpOnly, Secure, SameSite, host-only cookies; idle timeout | 1a | Header checks |
| Staff leaving: ending the membership ends sessions and tokens at once | 2 | Test |

### R5. Fraud by an insider at the school
*A cashier takes cash and cancels or never issues the receipt; a clerk grants a friend a concession; a teacher changes marks or attendance after the fact.* Likelihood: Medium. Impact: High.

| Control | Phase | Proof |
|---|---|---|
| Receipts are numbered without gaps and can only be cancelled, with approval and a reason | 4a | Series test; cancel workflow test |
| Maker-checker on cancellations, refunds, concessions, waivers, write-offs, vouchers; no self-approval | 1b, 4a | Approval tests |
| Day-end closing with counted cash and recorded differences; closed sessions cannot reopen | 4a | Test |
| Posted journal entries and allocations cannot be updated or deleted, even by the application | 4a | Database permission test |
| Nightly reconciliation of books against the student ledger | 4a | Check job tests |
| Every receipt is sent to the parent directly, so a receipt never issued is noticed | 4a | — |
| Attendance lock; marks lock; edits only by approval; all edits audit-logged with old and new values | 3a, 5 | Tests |
| Reports for the Principal: cancelled receipts, concessions granted, edits after lock, cash differences | 4a | — |
| Audit log is append-only | 1b | Database permission test |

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
| Personal-data export is a separate permission; every export logged with filter and row count; export files expire in 24 hours | 1b | Test |
| Page size caps and rate limits on list endpoints; unusual volumes alert the school admin and the platform | 1b | Test |
| Lists show masked mobile numbers to roles that do not need to call parents | 2 | Response-shape tests |
| No endpoint returns all guardians' contacts to a parent or a teacher outside their sections | 2 | Role tests |
| Backups and exports encrypted; access to backups limited and logged | 1a | Runbook |
| Tenant export for a leaving school needs two approvals (school admin and platform) | 1b | Test |

### R8. Messaging abuse
*An attacker triggers thousands of OTPs to premium numbers, or a compromised school account sends spam or phishing to all parents.* Likelihood: Medium. Impact: Medium (cost, sender reputation, blocked templates).

| Control | Phase | Proof |
|---|---|---|
| OTP sent only to numbers with a membership on that site; Indian mobile numbers only by default | 1a | Test |
| OTP limits per number, IP, and tenant; a daily tenant cap with an alert; CAPTCHA after repeated requests | 1a | Test |
| Paid messages draw from a prepaid wallet, which bounds any loss | 1b | Test |
| Only approved templates on paid channels; free-text bulk messages limited to in-app and push | 1b | Test |
| Bulk send above a size needs a second confirmation and shows the cost first | 3a | Test |
| Emergency broadcast is a separate permission | 3a | Test |

### R9. Web and API attacks
*Injection, cross-site scripting through names or circulars, request forgery, malicious uploads, or a template that runs code.* Likelihood: Medium. Impact: High.

| Control | Phase | Proof |
|---|---|---|
| Parameterised queries only; raw SQL banned outside reviewed classes | 1a | Arch test |
| Output escaped by default in Vue; rich text (circulars, homework) sanitised on the server with an allow-list | 3a | XSS tests |
| CSRF protection for cookie sessions; SameSite cookies | 1a | Test |
| Content Security Policy, HSTS, no-sniff, frame-ancestors | 1a | Header checks in CI |
| Uploads: type allow-list by content, size limits, virus scan, stored outside the web root, served by signed URL with download headers | 1b | Upload tests |
| School-edited document templates run in a sandboxed template language with no file, network, or code access; Gotenberg has no access to the internal network | 1b | Sandbox escape tests |
| Excel exports escape cells that begin with a formula character | 1b | Test |
| Mass assignment blocked; tenant columns never fillable | 1a | Arch test |
| Server-side request forgery: the server fetches only allow-listed hosts | 1b | Test |

### R10. Secrets, servers, and supply chain
*A leaked key, an unpatched server, or a malicious package.* Likelihood: Medium. Impact: Very high.

| Control | Phase | Proof |
|---|---|---|
| Secrets only in the server's environment; none in the repository; secret scanning in CI | 1a | CI |
| Separate database roles; the application role cannot change the schema or bypass row-level security | 1a | Test |
| Sensitive columns encrypted with a key held outside the database; a documented key-rotation procedure | 2 | Runbook |
| Only ports 80 and 443 open; SSH by key from known addresses; database and Redis not reachable from outside | 1a | Scan |
| Automatic OS security updates; weekly image rebuilds; dependency audit in CI with a rule that a high-severity finding blocks release | 1a | CI |
| Lock files committed; new dependencies need a `DECISIONS.md` entry | 1a | — |
| Encrypted, tested backups; restore drill monthly | 1a | Drill record |
| Error reports and logs contain IDs, never personal data, passwords, OTPs, or tokens | 1a | Log scrubbing test |

### R11. Platform insider or operator error
*A Vidyamesh support person browses a school's data; a production command is run against the wrong tenant; an AI coding agent runs a destructive command.* Likelihood: Medium. Impact: High.

| Control | Phase | Proof |
|---|---|---|
| No platform role reads school data except through impersonation with a reason and a time limit, visible to the school | 1b | Test |
| Impersonation cannot move money, approve, export, or see unmasked identifiers | 1b | Test |
| The platform database connection is usable only from the console code | 1a | Arch test |
| Production data is never copied to local or staging; staging uses seeded data | 1a | Policy |
| Destructive production operations (tenant deletion, bulk fixes) are scripted, reviewed, dry-run first, and logged | 1b | Runbook |
| AI agents work in local and CI environments only; they hold no production credentials | 1a | Policy |
| Migrations are backward compatible for one release, and a backup is confirmed before each production migration | 1a | Deploy script |

### R12. Loss of availability
*The single server fails, a bulk job starves the API, or a flood of requests arrives.* Likelihood: Medium. Impact: High at 8–10 am.

| Control | Phase | Proof |
|---|---|---|
| Memory limits per container; separate queues; PDF service isolated | 1a | Load test |
| Cloudflare in front; rate limits per IP, user, and tenant | 1a | Test |
| Offline attendance marking with later sync | 3a | Offline tests |
| Continuous log archiving and a rehearsed rebuild | 1a | Restore drill |
| Clear signals for moving to the Standard profile (document 13) | — | Monitoring |
| Status page and an incident runbook with who tells schools what | 1b | Runbook |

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
