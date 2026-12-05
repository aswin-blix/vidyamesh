# 03 – Multi-Tenant Strategy

Phase 0 deliverable 3. How Vidyamesh keeps each organization's data separate, how it knows which school a request belongs to, and how that is proven.

> **Built and tested on 05/12/2026 (Phase 1a M2).** Differences from the text below, found while building:
> - **Composite foreign key added.** Row-level security alone let organization scope write a row pairing its own organization with another organization's school. Every school-scoped table now has a foreign key `(organization_id, school_id) → schools (organization_id, id)`, so the database refuses the pair.
> - **Jobs** get their context from the queue payload hook and job events, not a per-job middleware (decision 33).
> - **Host lookup and scheduled fan-out** read through the platform connection (decision 32).
> - **A dispatch must happen inside the context**, not be returned out of it: Laravel sends a pending dispatch when the object is destroyed.
> - **`users` and `memberships` policies** (5.4), the `X-School` header, storage paths, and WebSocket channels are built with M3 and Phase 1b.

## 1. Model

- **Organization** is the tenant: the customer, the billing unit, and the outer boundary of data.
- **School** is a campus inside an organization. Most data belongs to one school.
- **Platform** data (plans, master lists, domains) belongs to no tenant.

Tables fall into four kinds:

| Kind | Columns | Examples | Row-level security |
|---|---|---|---|
| Platform | none | `plans`, `features`, `boards`, `states`, `domains` | Not needed; readable, written only by the platform role |
| Global identity | none | `users` | Special policy (Section 5.4) |
| Organization-scoped | `organization_id` | `organizations`, `legal_entities`, `bank_accounts`, `subscriptions`, `guardians` | Organization policy |
| School-scoped | `organization_id`, `school_id` | `students`, `student_enrollments`, `receipts`, `attendance_records` | School policy |

`organization_id` is repeated on school-scoped tables on purpose: every policy and index can then check the outer boundary without a join.

Guardians are organization-scoped, not school-scoped, because one parent often has children in two campuses of the same trust.

## 2. Tenant context

A single object, `TenantContext`, holds the answer to "who is asking, and inside which boundary" for the life of one request or one job:

| Field | Meaning |
|---|---|
| `scope` | `platform`, `organization`, or `school` |
| `organizationId` | Set for organization and school scope |
| `schoolId` | Set for school scope |
| `academicYearId` | The year the user is working in (defaults to the school's active year) |
| `userId` | The authenticated user |
| `impersonatorId` | Set during an impersonation session |

It is registered as a request-scoped service, so it can never survive from one request to the next. Code reads it; only the tenancy middleware and the job middleware may set it.

## 3. Resolving the context

The context is worked out on the server from things the client cannot forge.

### Web
1. The request host is looked up in the `domains` table (cached in Redis): `stmarys.vidyamesh.in` → organization 12, school 31.
2. The user is authenticated from the session cookie.
3. The user must have an active membership in that school, **or** an organization-level role in its organization, **or** a valid impersonation session. Otherwise the answer is 403.
4. The context is set to that school. The academic year comes from the user's saved choice, validated against the school.

Special hosts:
- `admin.vidyamesh.in` → platform scope, Super Admin and platform staff only.
- `{org-slug}.vidyamesh.in` for an organization with several campuses → organization scope (consolidated dashboards and organization-level operations). An organization with one school has only the school host.
- A list of reserved slugs (`admin`, `api`, `www`, `app`, `mail`, `status`, `docs`, and similar) can never be taken by a school.

### Mobile apps and API tokens
There is no school host. The app sends the chosen school's public ID in an `X-School` header. The server treats it only as a *request to enter* that school and applies the same membership check as above. A header naming a school the user does not belong to gets 403. This keeps the rule "never trust a tenant ID from the client": the ID selects among the user's own memberships and nothing more.

### Public pages
The admission form, pay-by-link, and QR verification pages have no logged-in user. The school comes from the host, and the single record comes from a signed, expiring token. The context is set to that school with a restricted `public` ability that can read and write only what that page needs.

## 4. Layer one: application scoping

- Tenant models use the `BelongsToOrganization` or `BelongsToSchool` trait. It adds a global scope that filters by the context, and fills `organization_id` and `school_id` on create. Passing these columns in mass assignment is not allowed.
- If a tenant model is queried with no context set, the scope throws an exception. Silence would be worse than an error.
- Route model binding goes through the same scopes, so `/students/{ulid}` for another school's student returns 404, not 403. (404 does not confirm that the record exists.)
- Policies check the record against the context again and then check the permission.
- Validation rules such as `exists` and `unique` use tenant-aware rule helpers, so a form cannot reference another tenant's record by ID.

## 5. Layer two: PostgreSQL row-level security

Layer one depends on every developer always doing the right thing. Layer two does not.

### 5.1 Database roles

| Role | Used by | Rights |
|---|---|---|
| `vidyamesh_owner` | Migrations only | Owns all tables |
| `vidyamesh_app` | API and queue workers for all tenant work | Read and write; **cannot bypass row-level security**; cannot change the schema |
| `vidyamesh_platform` | Super Admin console queries and platform jobs that must see across tenants | Bypasses row-level security; used through a separate Laravel connection that only code in `app/Platform/Console` may use |

### 5.2 Session settings

At the start of every request and every job the tenancy layer runs, on the database session:

```sql
SELECT set_config('app.scope', 'school', false),
       set_config('app.organization_id', '12', false),
       set_config('app.school_id', '31', false),
       set_config('app.user_id', '904', false);
```

and at the end it resets all four to empty. PHP-FPM opens a new connection for each request, so nothing can carry over between requests. Queue workers keep their connection, so the job middleware sets the values before a job and clears them in a `finally` block after it.

*Why not `SET LOCAL` in a transaction:* it would force every request into one long transaction. If PgBouncer is added later it must run in session mode, or this decision is revisited (see `DECISIONS.md` #11).

### 5.3 Policies

Helper functions keep policies short and fast:

```sql
CREATE FUNCTION app_org()    RETURNS bigint LANGUAGE sql STABLE AS
  $$ SELECT NULLIF(current_setting('app.organization_id', true), '')::bigint $$;
CREATE FUNCTION app_school() RETURNS bigint LANGUAGE sql STABLE AS
  $$ SELECT NULLIF(current_setting('app.school_id', true), '')::bigint $$;
CREATE FUNCTION app_scope()  RETURNS text   LANGUAGE sql STABLE AS
  $$ SELECT NULLIF(current_setting('app.scope', true), '') $$;
```

School-scoped table:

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

Organization-scoped tables use only the first condition.

What this gives:
- **No settings → no rows.** With nothing set, `app_org()` is null, the comparison is null, and every query returns nothing and every write fails.
- **Organization scope** sees all schools of its own organization and nothing else.
- **`WITH CHECK`** stops a row being written into, or moved to, another tenant.
- The `(SELECT …)` wrapping lets PostgreSQL evaluate each function once per query instead of once per row.

### 5.4 Tables that need a different policy

- **`users`** is global. A tenant may see a user only through a membership. Policy: a row is visible if it is the current user (`id = app_user()`), or the user has a membership in the current organization. Creating a user and looking one up by mobile number at login go through two narrow `SECURITY DEFINER` functions, so the application role never has free read access to all users.
- **`memberships`** must be listed across tenants at login, before a school is chosen. Policy: visible if `user_id = app_user()` or the row matches the current tenant.
- **Audit and message logs** are append-only for the application role: insert and select are allowed, update and delete are not.
- **Journal lines and posted financial documents:** update and delete are revoked from the application role at the database level, in addition to the tenant policy.

### 5.5 Making it impossible to forget

- Tenant tables are created only through a migration helper, `tenantTable()`, which adds the columns, foreign keys, the leading `school_id` index, and the policy.
- A CI test reads the PostgreSQL catalog and fails if any table that has an `organization_id` column lacks forced row-level security and a policy.
- The CI database is always PostgreSQL with the real roles. Tests never run as a superuser, because a superuser bypasses the policies and would hide mistakes.

## 6. Unique rules and indexes

- Every unique rule on tenant data includes the tenant: `UNIQUE (school_id, admission_no)`, `UNIQUE (school_id, receipt_series_id, receipt_no)`.
- Indexes on school-scoped tables start with `school_id`.
- Foreign keys between tenant tables are composite where it is cheap to do so (`(school_id, student_id)` referencing `(school_id, id)`), so the database itself refuses a row that links two schools' records. Batch 0B's ERD marks which relations use this.

## 7. Tenant context outside HTTP

| Place | Rule |
|---|---|
| **Queued jobs** | The context is added to every job payload automatically when the job is dispatched. Before the job runs, middleware restores it in PHP and on the database session; afterwards it clears it. A job with no context fails immediately, unless its class is marked `PlatformJob`. |
| **Scheduled commands** | A scheduled command never does tenant work itself. It runs as a `PlatformJob`, lists the schools concerned, and dispatches one tenant job per school. |
| **Cache** | Keys are built through a helper that prefixes `org:{id}:school:{id}:`. Using the cache facade directly for tenant data is blocked by the architecture test. |
| **File storage** | Paths start with `org/{org-ulid}/school/{school-ulid}/`. The storage service builds the path from the context; callers cannot supply a prefix. Signed URLs are issued only after a policy check. |
| **WebSocket channels** | Private channels are named `school.{school-ulid}.…` and `user.{user-ulid}`. Channel authorization checks membership. |
| **Notifications and messages** | Every message row carries the school. Templates and credit wallets are looked up through the context. |
| **Search** | PostgreSQL full-text queries run through the same policies. If a search engine is added later, each query carries a tenant filter enforced by a scoped key. |
| **Logs and error reports** | Tagged with organization and school IDs; no personal data. |
| **Exports** | Generated files are stored under the tenant's path and expire. |

## 8. Roles across the three scopes

The spec stores roles with `spatie/laravel-permission` and its "teams" feature. That feature allows one team at a time, but a Group Admin's role must apply inside every school of the organization.

Design:

- A table `access_scopes` has one row for the platform, one for each organization, and one for each school. Its ID is the "team" in the permission tables.
- A role belongs to a scope *level* (platform, organization, school). Role templates are defined once; each new school receives a copy of the school-level templates, which it can then edit, and it can add custom roles.
- A user is given a role *at a scope*: Accountant at school 31, Group Admin at organization 12.
- A small `PermissionResolver` computes a user's effective permissions for the current context by combining roles along the chain **school → its organization → platform**, and caches the result in Redis. The cache entry is dropped whenever that user's roles, or a role's permissions, change.
- `Gate::before` asks the resolver. Policies then apply record-level rules (a subject teacher sees only their sections; a parent sees only their children).
- Organization-level roles are read-mostly by default. What a Group Admin may change inside a school is set in the permission matrix (batch 0B), not assumed.

## 9. Domains, certificates, and cookies

### Addresses
- `*.vidyamesh.in` is one wildcard DNS record and one wildcard certificate, served through Cloudflare.
- A **custom domain** is added by the school admin, who creates a CNAME to `domains.vidyamesh.in`. Vidyamesh verifies the record, marks the domain verified in the `domains` table, and from then on Caddy issues and renews its certificate automatically. Before issuing, Caddy asks an internal endpoint whether the host is a verified domain, so nobody can make the server request certificates for arbitrary names.
- Custom domains reach the server directly, not through Cloudflare's free plan, which does not cover other people's domains.

### One host serves both the app and the API
For each school, the Vue app and `/api` are on the same host. Consequences:
- No cross-origin requests, so no CORS configuration to get wrong.
- The session cookie is **host-only**. A script on one school's site can never read or send another school's session.
- Sanctum's list of "stateful" hosts is set per request from the resolved domain rather than from a static list.

### Moving between schools
Because cookies are host-only, a user who switches to a school on another host needs a new session there. The switcher calls the API, which creates a **single-use handoff token** valid for 30 seconds and bound to that user and target school; the browser is redirected to the target host, which exchanges the token for a session. Impersonation uses the same mechanism (document 07).

## 10. Proving isolation

These run in CI on every push.

1. **Per-model test (generated).** For every tenant model: create a record in School A; as a user of School B, try to list, view, update, and delete it through the API. Expect it missing from lists and 404 for the rest. The same for two schools in the *same* organization, and for two organizations.
2. **Write-across test.** As School B, submit forms that reference School A's records by ID (a student, a fee head, a section). Expect a validation error.
3. **No-context test.** With no tenant settings, a direct query on each tenant table as the application role returns zero rows, and an insert fails.
4. **Catalog test.** Every table with `organization_id` has forced row-level security and a policy.
5. **Architecture test.** No `withoutGlobalScopes`, `DB::table`, raw SQL, direct cache facade, or platform connection outside the allow-listed classes.
6. **Job test.** A job dispatched in School A runs with School A's context; a tenant job dispatched with no context fails; after a job, the worker's settings are empty.
7. **Organization-scope test.** A Group Admin of organization 12 sees all its schools and none of organization 13's.
8. **Storage and channel tests.** A signed URL or a WebSocket subscription for another school's resource is refused.
9. **Header test.** `X-School` naming a school the user does not belong to returns 403.

A failing isolation test blocks the merge. There is no "skip" for these.

## 11. Tenant lifecycle

| State | Effect |
|---|---|
| Trial / Active | Normal use |
| Grace | Normal use with warnings to admins |
| Suspended | Read-only for staff; parents can still see past receipts and report cards; no messages sent |
| Leaving | Full export produced in open formats (CSV, JSON, original files) |
| Deleted | Data removed after the retention period, with a deletion certificate; backups age out on their normal schedule |

The state is checked in the tenancy middleware, so it cannot be bypassed by any single module.

## 12. Path to a dedicated database (documented, not built)

- All tenant models use a connection named `tenant`. Today it points at the shared database.
- For an Enterprise customer, the `domains` lookup would also return a connection name, and the tenancy layer would point `tenant` at that customer's own database before any query runs.
- Platform tables and `users` stay in the central database. Tenant tables refer to users by ID; in a dedicated database those references are not enforced by a foreign key.
- To keep this path open: no query may join a tenant table to a platform table other than `users`, and reports that span organizations run only in the platform console. The architecture test checks the first rule.

## Changes during Phase 1a M4

- Roles use our own tables, not `spatie/laravel-permission` (decision 43). Roles are held through memberships (decision 44).
- `roles` takes its level, organization and school from its access scope through a database trigger; application code sets only `access_scope_id`.
- The resolver does not cache in Redis yet (decision 47).

