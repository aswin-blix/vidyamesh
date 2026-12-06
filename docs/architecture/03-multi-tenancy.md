# 03 – Multi-Tenant Strategy

Phase 0 deliverable 3. How Vidyamesh keeps each organization's data separate, how it knows which school a request belongs to, and how that is proven.

> Updated 05/12/2026 to match what was built in Phase 1a and Phase 1b M1–M3 part A, and decisions 32, 33, 34, 37, 38, 43, 44, 47, 48, 57, 60, 68 and 72.

## 1. Model

- **Organization** is the tenant: the customer, the billing unit, and the outer boundary of data.
- **School** is a campus inside an organization. Most data belongs to one school.
- **Platform** data (plans, master lists, domains) belongs to no tenant.

Tables fall into these kinds:

| Kind | Columns | Examples | Row-level security |
|---|---|---|---|
| Platform | none, or an `organization_id` that is not a boundary | `domains`, `access_scopes`, `permissions`, `plans`, `features`, `plan_features`; later `boards`, `states` | Not needed; the application role can read them and cannot write them (`TenantSchema::platformTable`) |
| Global identity | none | `users` | Special policy (Section 5.4) |
| Private identity | none | `user_devices`, `personal_access_tokens`, `login_events` | The application role has no rights at all; only the identity store reads and writes them (decision 37) |
| Organization-scoped | `organization_id` | `organizations`, `notification_preferences`, `subscriptions` (read-only for the application role, decision 73), `legal_entities`, `bank_accounts` (decision 79), `guardians` (decision 94) | Organization policy |
| Organization or school | `organization_id`, nullable `school_id` | `credit_wallets`, `credit_transactions` | A school sees its own rows and its organization's (no school); the organization sees all of them |
| School-scoped | `organization_id`, `school_id` | `files`, `number_sequences`, `approval_*`, `custom_field_definitions`, `message_templates`, `messages`, `document_templates`, `generated_documents`, `implementation_items` (read-only for the application role, decision 75), `students` and their enrollments, `guardian_student` (decision 94); later `receipts`, `attendance_records` | School policy |

`memberships`, `roles`, `role_permissions`, `role_assignments` and `audit_logs` span more than one scope and have their own policies (Sections 5.4 and 8).

`organization_id` is repeated on school-scoped tables on purpose: every policy and index can then check the outer boundary without a join.

Guardians are organization-scoped, not school-scoped, because one parent often has children in two campuses of the same trust. Their links to students (`guardian_student`) are school-scoped, so each campus sees only its own children (decision 94).

## 2. Tenant context

A single object, `TenantContext`, holds the answer to "who is asking, and inside which boundary" for the life of one request or one job:

| Field | Meaning |
|---|---|
| `scope` | `platform`, `organization`, or `school` |
| `organizationId` | Set for organization and school scope |
| `schoolId` | Set for school scope |
| `academicYearId` | The year the user is working in (defaults to the school's current year). Academic years exist (decision 81), but nothing sets or reads this yet; it is filled with the first screens that read a year (Phase 2), together with the year switcher. |
| `userId` | The authenticated user |
| `impersonatorId` | The Vidyamesh staff member during a support session (decision 76); set by the `member` middleware from the running session |

It is an immutable value held by the `Tenancy` service, which is cleared at the end of every request and job, so it can never survive from one request to the next. Code reads it. Only the tenancy layer sets it: `ResolveTenant` (from the host), the `member` middleware (adds the user), the queue bridge (restores it for a job), `SchoolFanOut` (scheduled work), and `Tenancy::run()`, which puts back the previous context when its callback ends, even on failure.

## 3. Resolving the context

The context is worked out on the server from things the client cannot forge.

### Web
1. The request host is looked up in the `domains` table by `DomainResolver` (cached for 5 minutes; a status or domain change clears it at once): `stmarys.vidyamesh.in` → organization 12, school 31. An unknown host, an unverified custom domain, and a pending or deleted organization all answer 404 alike.
2. The user is authenticated from the session cookie.
3. The user must have an active membership in that school, **or** an organization-level membership in its organization, **or** a running support session for that membership (decision 76), which keeps it to that one membership and ends with a 401 when its time is up or it is ended. Otherwise the answer is 403. The device behind the session must not have been signed out (decision 39), and idle limits apply.
4. The context is set to that school. The academic year will come from the user's saved choice, validated against the school.

Special hosts:
- `admin.vidyamesh.in` → platform scope, Super Admin and platform staff only. The Super Admin console lives here (decision 72).
- `app.vidyamesh.in` → no tenant; used by the mobile app (decision 38, below) and by the public sign-up at `/sign-up` (decision 74).
- `{org-slug}.vidyamesh.in` for an organization with several campuses → organization scope (consolidated dashboards and organization-level operations). An organization with one school has only the school host.
- Reserved slugs can never be taken by a school or organization. The list is in `config/tenancy.php` (`admin`, `api`, `www`, `app`, `mail`, `status`, `docs`, `domains`, `verify`, `reverb` and others).

### Mobile apps and API tokens
There is no school host. The app talks to `app.{base domain}` and, after sign-in, sends the chosen school's public ID in an `X-School` header (decision 38). The server treats it only as a *request to enter* that school and applies the same membership check as above. A header naming a school the user does not belong to gets 403. Without the header there is no tenant context and only routes about the person themselves (`member:personal`) work. This keeps the rule "never trust a tenant ID from the client": the ID selects among the user's own memberships and nothing more.

### Public pages
Public pages have no logged-in user. The school comes from the host.
- **Document check** (built): `/verify/{code}` on the school's own address calls `GET /api/v1/verify/{code}`. The 16-character code is the only key; it is limited to 20 checks a minute per address, and another school's address or the app address knows nothing of it (decision 71).
- **Sign-up** (built): `/sign-up` on the app address, which has no tenant. Its API answers only there. Everything after the first form needs the key of the private link emailed to the applicant, sent in an `X-Signup-Key` header; the key follows `#` in the link, so it never reaches a server log. The records are platform tables only the console reaches (decision 74).
- **Admission form and pay-by-link** (Phases 6 and 4a): the single record comes from a signed, expiring token. The context is set to that school with a restricted `public` ability that can read and write only what that page needs.

## 4. Layer one: application scoping

- Tenant models implement `TenantOwnedModel` and use the `BelongsToOrganization` or `BelongsToSchool` trait. It adds a global scope that filters by the context, and fills `organization_id` and `school_id` on create from the context, ignoring whatever the caller passed. A record can never change school or organization.
- If a tenant model is queried with no context set, the scope throws an exception. Silence would be worse than an error.
- Route model binding goes through the same scopes, so `/students/{ulid}` for another school's student returns 404, not 403. (404 does not confirm that the record exists.)
- Policies check the record against the context again and then check the permission.
- Validation rules such as `exists` and `unique` use tenant-aware rule helpers, so a form cannot reference another tenant's record by ID. (The helpers come with the first module whose forms reference other records.)

## 5. Layer two: PostgreSQL row-level security

Layer one depends on every developer always doing the right thing. Layer two does not.

### 5.1 Database roles

Each role has its own Laravel connection to the same database.

| Role | Connection | Used by | Rights |
|---|---|---|---|
| `vidyamesh_owner` | `owner` | Migrations and other schema commands, which switch to it automatically (decision 34), and `partitions:ensure` | Owns all tables. Locally it is the Docker superuser; on servers it must not be. |
| `vidyamesh_app` | `tenant` (the default) | API and queue workers for all tenant work | Read and write; **cannot bypass row-level security**; cannot change the schema |
| `vidyamesh_platform` | `platform` | Super Admin console, the identity store, and scheduled fan-out | Bypasses row-level security. Only `app/Platform/Console`, `app/Platform/Identity/Store`, `DomainResolver` and `SchoolFanOut` may use it; the architecture test holds the list (decisions 32, 37) |

The `migrations` table is closed to the application and platform roles (decision 48).

### 5.2 Session settings

At the start of every request and every job the tenancy layer runs, on the database session:

```sql
SELECT set_config('app.scope', 'school', false),
       set_config('app.organization_id', '12', false),
       set_config('app.school_id', '31', false),
       set_config('app.user_id', '904', false);
```

and at the end it resets all four to empty. If the reset itself fails outside a transaction, the connection is dropped, so the next one starts with nothing set. Queue workers keep their process between jobs, so the queue bridge sets the values before each job and clears them after it, also when the job fails.

*Why not `SET LOCAL` in a transaction:* it would force every request into one long transaction. If PgBouncer is added later it must run in session mode, or this decision is revisited (see `DECISIONS.md` #11).

### 5.3 Policies

Helper functions keep policies short and fast:

```sql
CREATE FUNCTION app_org()    RETURNS bigint LANGUAGE sql STABLE AS
  $$ SELECT NULLIF(current_setting('app.organization_id', true), '')::bigint $$;
CREATE FUNCTION app_school() RETURNS bigint LANGUAGE sql STABLE AS
  $$ SELECT NULLIF(current_setting('app.school_id', true), '')::bigint $$;
CREATE FUNCTION app_user()   RETURNS bigint LANGUAGE sql STABLE AS
  $$ SELECT NULLIF(current_setting('app.user_id', true), '')::bigint $$;
CREATE FUNCTION app_scope()  RETURNS text   LANGUAGE sql STABLE AS
  $$ SELECT NULLIF(current_setting('app.scope', true), '') $$;
```

School-scoped table (the policy `tenantTable()` writes):

```sql
ALTER TABLE students ENABLE ROW LEVEL SECURITY;
ALTER TABLE students FORCE ROW LEVEL SECURITY;

CREATE POLICY tenant_isolation ON students
  USING (
    organization_id = (SELECT app_org())
    AND (school_id = (SELECT app_school()) OR (SELECT app_scope()) = 'organization')
  )
  WITH CHECK (
    organization_id = (SELECT app_org())
    AND (school_id = (SELECT app_school()) OR (SELECT app_scope()) = 'organization')
  );
```

Organization-scoped tables use only the first condition. Organization-or-school tables add `school_id IS NULL` to the second.

What this gives:
- **No settings → no rows.** With nothing set, `app_org()` is null, the comparison is null, and every query returns nothing and every write fails.
- **Organization scope** sees all schools of its own organization and nothing else.
- **`WITH CHECK`** stops a row being written into, or moved to, another tenant.
- The `(SELECT …)` wrapping lets PostgreSQL evaluate each function once per query instead of once per row.

### 5.4 Tables that need a different policy

- **`users`** is global. Policy: a row is visible if it is the current user (`id = app_user()`), or the user has a membership in the current organization. The application role may read only the public columns (ID, public ID, name, mobile, email, locale, status, last sign-in, timestamps) and may write nothing. Creating a user, looking one up by mobile number at sign-in, and reading passwords and two-step secrets happen only in `app/Platform/Identity/Store`, on the platform connection (decision 37). Everything else asks `UserDirectory`. This replaces the two `SECURITY DEFINER` functions first planned here: with forced row-level security and an owner that is not a superuser, such functions would themselves be filtered (decision 32).
- **`user_devices`, `personal_access_tokens`, `login_events`** are closed to the application role entirely. `login_events` cannot be changed or deleted by the platform role either.
- **`memberships`** must be listed across tenants at sign-in, before a school is chosen. Read policy: visible if `user_id = app_user()`, or the row is in the current tenant, or it is an organization-level membership of the current organization (so a school sees its group admins' names). Writes only inside the current tenant.
- **`roles`, `role_permissions`, `role_assignments`**: see Section 8.
- **`audit_logs`** rows belong to a school, an organization (no school), or the platform (no organization). Each scope writes only its own rows; an organization also reads its schools' rows; platform rows are read only in platform scope (decision 57).
- **Append-only** (insert and select only): `audit_logs` (for the platform role too), `approval_actions`, `credit_transactions`, and later journal lines.
- **Never deleted**, though some columns change: `number_sequences` (counters move forward only, by trigger; decision 55), `approval_requests`, `custom_field_definitions` (archived instead), `credit_wallets`. `document_templates` allows only `is_active` to change; `generated_documents` only its file and cancel columns (decision 71).
- **`messages` and `notifications`** use the plain school policy. They are not append-only, because delivery status and read time change.
- **Journal lines and posted financial documents:** update and delete are revoked from the application role at the database level, in addition to the tenant policy.

### 5.5 Making it impossible to forget

- Tenant tables are created only through `TenantSchema::tenantTable()`, which adds `id`, `ulid`, the tenant columns, a composite foreign key `(organization_id, school_id) → schools (organization_id, id)`, the leading `school_id` index, and the policy. The composite key is needed because row-level security alone let organization scope write a row pairing its own organization with another organization's school. Partitioned tables use `TenantSchema::partitionedByMonth()` with `isolateBySchool()`. The architecture test refuses `Schema::create` outside a short list of migrations.
- A CI test reads the PostgreSQL catalog and fails if any table that has an `organization_id` column lacks forced row-level security and a policy. The only exceptions are the platform tables `domains` and `access_scopes`, and the private identity tables. A second test checks that every table the application role can write has forced row-level security, except the framework's queue tables.
- The CI database is always PostgreSQL with the real roles. Tests never run as a superuser, because a superuser bypasses the policies and would hide mistakes.

## 6. Unique rules and indexes

- Every unique rule on tenant data includes the tenant: `UNIQUE (school_id, admission_no)`, `UNIQUE (school_id, receipt_series_id, receipt_no)`.
- Indexes on school-scoped tables start with `school_id`.
- Foreign keys between tenant tables are composite where it is cheap to do so (`(school_id, student_id)` referencing `(school_id, id)`), so the database itself refuses a row that links two schools' records. `tenantTable()` adds `UNIQUE (school_id, id)` to every school table as the target; the approval tables already use it. Batch 0B's ERD marks which relations use this.

## 7. Tenant context outside HTTP

| Place | Rule |
|---|---|
| **Queued jobs** | The context is added to every job payload automatically when the job is dispatched, through the queue payload hook (decision 33). Before the job runs, the job events restore it in PHP and on the database session; afterwards they clear it. A job with no context fails immediately, unless its class is marked `PlatformJob`. A job must be dispatched as a statement inside the context, not returned out of a closure, because Laravel sends a pending dispatch when the object is destroyed. |
| **Scheduled commands** | A scheduled command never does tenant work in platform scope. It calls `SchoolFanOut::eachActiveSchool()`, which lists active schools of active or grace organizations through the platform connection and runs the callback once per school inside that school's context; jobs dispatched there carry the school. |
| **Cache** | Tenant data goes through `TenantCache`, which prefixes keys with `org:{id}:` or `org:{id}:school:{id}:`. The architecture test refuses the cache facade in `app/Modules`. |
| **File storage** | Paths are `org/{org-ulid}/school/{school-ulid}/{category}/{year}/{month}/…`. `FileStorage` builds the path from the context and is the only class allowed to reach the bucket (architecture test; decision 60). Signed URLs are issued only after the owning record's `view` policy. |
| **WebSocket channels** | Private channels named by school: `school.{school-ulid}.user.{user-ulid}` (decision 68). `PersonalChannel` authorises a subscription only when both IDs are the request's own school and signed-in person. A new channel kind needs the same check. Only IDs are broadcast. |
| **Notifications and messages** | Every message and notification row carries the school. Templates are looked up through the context; a paid message is charged to the school's wallet first, then the organization's. |
| **Search** | PostgreSQL full-text queries run through the same policies. If a search engine is added later, each query carries a tenant filter enforced by a scoped key. |
| **Logs and error reports** | Tagged with organization and school IDs; no personal data. |
| **Exports** | Generated files are stored under the tenant's path and expire. |

## 8. Roles across the three scopes

Roles use four tables of our own, not `spatie/laravel-permission` (decision 43). Spatie caches every role under one global key, which with school-level custom roles under row-level security would be filled in one school and read in another, and it holds only one team at a time.

Design:

- A table `access_scopes` has one row for the platform, one for each organization, and one for each school.
- `permissions` is the catalogue, synced from each area's `permissions.php` by `php artisan access:sync`. It is a platform table: the application reads it and cannot write it.
- A role belongs to one access scope. Its `level`, `organization_id` and `school_id` are filled from the scope by a database trigger; application code sets only `access_scope_id`. Role templates are defined once in `app/Platform/Access/role_templates.php`; the platform, each organization and each school get their own copies, which they can edit, and a school can add its own roles. A copy that still matches its template (`template_hash`) follows later template changes.
- `role_permissions` lists what each role may do.
- A role is held through a **membership**, not by a user directly (decision 44): `role_assignments` links a role to a membership, and a composite foreign key makes the role and the membership share the same access scope. A teacher acting as a parent gets only the parent membership's permissions.
- `PermissionResolver` works out the effective permissions for the current context: in a school, the active membership's roles plus the person's organization roles; on the admin host, their platform roles. It does this once per request with one indexed query and does not cache in Redis (decision 47).
- `Gate::before` answers permission names from the resolver. Policies then apply record-level rules (a subject teacher sees only their sections; a parent sees only their children).
- A person can grant only permissions they hold, and no change may leave a school or organization without anyone holding `access.role.manage` (decision 46).
- Policies: a school reads its own roles and its organization's; an organization reads its own and all its schools'; platform roles are read only in platform scope. A school writes only its own roles, an organization only its organization-level roles; platform roles are changed only through the console. The join tables follow their role, and their rows are added or removed, never changed.
- Organization-level roles are read-mostly by default. What a Group Admin may change inside a school is set in the permission matrix (document 08), not assumed.

## 9. Domains, certificates, and cookies

### Addresses
- `*.vidyamesh.in` is one wildcard DNS record and one wildcard certificate, served through Cloudflare. A school's platform subdomain always keeps working.
- A **custom domain** is added in the Super Admin console (and, from M4, by the school admin) as unverified, with a random token. Staff can check it at once with **Check now**, and `domains:check` checks every unverified custom domain added in the last 7 days each hour (decision 74). It is verified when its DNS has either a CNAME to `domains.vidyamesh.in` or, for a bare domain that cannot have a CNAME, a TXT record `_vidyamesh.{host}` holding the token (decision 72). The check goes through a `DnsLookup` interface. A verified custom domain can become the school's primary address. Unverified or non-primary custom domains can be removed; platform subdomains cannot.
- From then on Caddy issues and renews its certificate automatically. Before issuing, Caddy asks an internal endpoint whether the host is a verified domain, so nobody can make the server request certificates for arbitrary names (decision 14; the endpoint is built with the first deploy).
- When a custom domain is verified, it must also be added to the bucket's CORS rules for browser uploads (decision 60) and to Reverb's allowed origins, which today cover only `*.{base domain}`.
- Custom domains reach the server directly, not through Cloudflare's free plan, which does not cover other people's domains.

### One host serves both the app and the API
For each school, the Vue app and `/api` are on the same host (decision 12). Consequences:
- No cross-origin requests, so no CORS configuration to get wrong.
- The session cookie is **host-only**. A script on one school's site can never read or send another school's session.
- Sanctum's list of "stateful" hosts is the current request's host, not a static list.

### Moving between schools
Because cookies are host-only, a user who switches to a school on another host needs a new session there. The switcher calls the API, which creates a **single-use handoff token** valid for 30 seconds and bound to that user, the target host and the IP; the browser is redirected to the target host, which exchanges the token for a session. Impersonation will use the same mechanism (document 07). On the same host, the switch happens in place.

## 10. Proving isolation

These run in CI on every push (`tests/Isolation`, `tests/Arch`).

1. **Per-model test.** For every tenant model: create a record in School A; as a user of School B, try to list, view, update, and delete it through the API. Expect it missing from lists and 404 for the rest. The same for two schools in the *same* organization, and for two organizations. Until the first business module, two test-only tables stand in.
2. **Write-across test.** As School B, submit forms that reference School A's records by ID (a student, a fee head, a section). Expect a validation error. Arrives with the first module whose forms reference other records.
3. **No-context test.** With no tenant settings, a direct query on each tenant table as the application role returns zero rows, and an insert fails.
4. **Catalog tests.** Every table with `organization_id` has forced row-level security and a policy; every table the application role can write is covered; the private identity tables and every partition are closed to it; it reads only the public columns of `users`.
5. **Architecture test.** No `withoutGlobalScopes`, raw SQL outside the tenancy database layer, cache facade in modules, bucket access outside `FileStorage`, `owner` connection in application code, or platform connection outside the allow-listed classes.
6. **Job test.** A job dispatched in School A runs with School A's context on a real worker; a tenant job dispatched with no context fails; after a job, even a failed one, the worker's settings are empty; scheduled fan-out visits each active school in its own context.
7. **Organization-scope test.** A Group Admin of organization 12 sees all its schools and none of organization 13's.
8. **Storage and channel tests.** A file of another school is not shown, and a WebSocket subscription for another school or person is refused.
9. **Header test.** `X-School` naming a school the user does not belong to returns 403.

A failing isolation test blocks the merge. There is no "skip" for these.

## 11. Tenant lifecycle

Organization statuses: `pending`, `active`, `grace`, `suspended`, `leaving`, `deleted`. A trial is a subscription status, not an organization status (decision 73).

The subscription moves the organization's status (decision 73). Every day at 00:30 IST `subscriptions:advance` takes a trial past its end, or a paid period past its paid-until date, to grace for 15 days (`plans.grace_days`) and the organization from active to grace; when grace ends the subscription expires and the organization is suspended. Renewing in the console makes it active again; cancelling suspends it at once. A status set by hand for another reason is left alone by the daily move, which only takes active to grace and grace to suspended. Each change is in the platform audit log with its reason.

| State | Effect |
|---|---|
| Pending | Hidden: every address answers 404 until approved |
| Active (and trial) | Normal use |
| Grace | Normal use; people holding `billing.subscription.view` see when the workspace becomes read-only |
| Suspended | Read-only for staff (built: every write is refused with 403 except sign-in routes, and every screen says so); parents can still see past receipts and report cards; no messages sent. Scheduled work skips it. |
| Leaving | Read-only, as suspended. Full export produced in open formats (CSV, JSON, original files) |
| Deleted | Hidden at once; data removed after the retention period, with a deletion certificate; backups age out on their normal schedule |

A sign-up becomes an organization only when staff approve it, so it starts active, with a trial (decision 74). `pending` remains for an organization staff create and hold back.

A status change is made in the Super Admin console and needs a reason, which goes to the platform audit log (decision 72). The state is checked in the tenancy middleware, so it cannot be bypassed by any single module.

## 12. Path to a dedicated database (documented, not built)

- All tenant models use the connection named `tenant`. Today it points at the shared database.
- For an Enterprise customer, the `domains` lookup would also return a connection name, and the tenancy layer would point `tenant` at that customer's own database before any query runs.
- Platform tables and `users` stay in the central database. Tenant tables refer to users by ID; in a dedicated database those references are not enforced by a foreign key.
- To keep this path open: no query may join a tenant table to a platform table other than `users`, and reports that span organizations run only in the platform console. An architecture test for the first rule is still to be written.
