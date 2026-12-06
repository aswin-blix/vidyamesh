# 02 – System Architecture

Phase 0 deliverable 2. The parts of the system, how a request moves through them, and what runs where.

> Updated 05/12/2026 to match decisions 30, 31, 47, 53, 57, 58, 59, 65–68, 71 and 28.

## 1. Style

Vidyamesh is a **modular monolith**: one Laravel project divided into modules with clear boundaries. The Vue app lives in the same project, in `resources/js`, and is built by Laravel's Vite plugin (decision 30). It still reaches the server only through `/api/v1`: no Blade pages and no Inertia, because the mobile apps use the same API. This is a deliberate choice over microservices. A small team can run it on one server, a database transaction can span fees and accounting, and a module can still be split out later because the boundaries are enforced by tests.

Two supporting services run beside the monolith because they have very different resource needs: **Gotenberg** (PDF rendering) and **Reverb** (WebSockets). A third, **ClamAV**, scans uploaded files on servers (decision 59).

### Where the code lives

| Part | Place |
|---|---|
| Platform areas (tenancy, identity, access, audit, sequences, files, approvals, custom fields, messaging, documents, Super Admin console) | `app/Platform/<Area>/`, each with its own service provider and `permissions.php` |
| Business modules (Phase 2 onwards) | `app/Modules/<Module>/` |
| Channel drivers (email, in-app, FCM push, fake SMS / WhatsApp / voice) | `app/Platform/Messaging/Drivers` |
| Gotenberg client and template renderer | `app/Platform/Documents/Rendering` |
| Virus scanner (`VirusScanner` contract, ClamAV and `skip` drivers) | `app/Platform/Files/Scanning` |
| Every API route, including public and webhook routes | `routes/api.php` (prefix `/api/v1`) |
| Scheduled tasks and console commands | `routes/console.php` |
| Screens for platform areas | `resources/js/pages/<area>/` (access, account, approvals, audit, auth, console, dev, messaging, public, settings) |
| Screens for business modules | `resources/js/modules/<module>/` |
| API calls from the screens | `resources/js/api/<module>.js` |
| Screen text | `resources/js/i18n/locales/{en,ta,hi}.js`; server text in `lang/en/*.php`, with `ta` and `hi` for message templates |
| Local services | `compose.yaml`, with files under `infra/docker/` |

There is no `app/Integrations/` folder yet. The architecture test already stops code there from depending on `App\Platform` or `App\Modules`, for when external adapters such as payment gateways (Phase 4a) are placed there.

## 2. Diagram

```mermaid
flowchart TB
    subgraph Clients
        W[Web browser<br/>Vue SPA]
        M[Android / iOS app<br/>Capacitor + same Vue code]
        P[Public pages<br/>admission form, pay-by-link, QR verify]
    end

    CF[Cloudflare<br/>DNS, CDN, WAF]
    CD[Caddy<br/>TLS, static files, reverse proxy]

    subgraph App["Laravel application (one codebase, several processes)"]
        API[API workers<br/>PHP-FPM, /api/v1]
        Q[Queue workers<br/>Horizon]
        S[Scheduler]
        RV[Reverb<br/>WebSockets]
    end

    PG[(PostgreSQL<br/>row-level security)]
    RD[(Redis<br/>cache, queues, sessions, rate limits)]
    OBJ[(Object storage<br/>private bucket, S3 API)]
    GB[Gotenberg<br/>PDF service]
    AV[ClamAV<br/>virus scan]

    subgraph External["External services (each behind an adapter)"]
        PGW[Payment gateways<br/>Razorpay, Cashfree, PayU]
        SMS["SMS (DLT)"]
        WA[WhatsApp Business]
        VO[Voice / IVR]
        EM[Email<br/>Amazon SES]
        FCM[Push<br/>FCM HTTP v1]
        DEV[Biometric and GPS providers]
    end

    W --> CF --> CD
    P --> CF
    M --> CF
    CD --> API
    CD --> RV
    API --> PG
    API --> RD
    API --> OBJ
    API --> GB
    Q --> PG
    Q --> RD
    Q --> OBJ
    Q --> GB
    Q --> AV
    S --> RD
    RV --> RD
    Q --> SMS & WA & VO & EM & FCM
    API --> PGW
    PGW -- webhooks --> CD
    DEV -- device pushes --> CD
```

Custom school domains point straight at Caddy, which issues their certificates; `*.vidyamesh.in` goes through Cloudflare (see document 03).

## 3. Components

| Component | Job | Notes |
|---|---|---|
| Vue SPA | All screens for every role | One build, from `resources/js` in the Laravel project (decision 30). Routes are lazy-loaded, so a parent's phone never downloads the accountant's screens. Fonts are self-hosted (decision 49). |
| Capacitor apps | The same SPA packaged for the stores | Adds push, secure token storage, camera, and offline storage. One app for all schools, talking to `app.{base domain}` with the `X-School` header (decisions 27, 38). |
| Cloudflare | DNS, caching of static files, basic firewall | Free plan. API responses are not cached. |
| Caddy | HTTPS, serves the built SPA, forwards `/api` to PHP and `/app` to Reverb | Issues certificates automatically, including for custom domains. |
| API workers | Answer HTTP requests | Stateless. Anything slower than about a second is handed to a queue. |
| Queue workers (Horizon) | Messages, PDFs, file scans, imports, exports, postings, reports | Separate queues so one slow kind of work cannot block another (Section 6). Horizon is added with the first server; locally `php artisan queue:work` runs the queues. |
| Scheduler | Starts recurring work | A scheduled command visits each active school through `SchoolFanOut`, inside that school's context, and dispatches the heavy work as jobs. |
| Reverb | Pushes live updates to open screens | Private channels named by school, `school.{school}.user.{user}` with public IDs, authorised at `/api/v1/broadcasting/auth` (decision 68). Only IDs are broadcast; the screen fetches the record. The bell polls every five minutes with a socket and every minute without. |
| PostgreSQL | All business data | Row-level security on every tenant table. |
| Redis | Cache, queues, sessions, rate limits, OTPs | Losing Redis must never lose business data. Anything that must survive is in PostgreSQL. `phpredis` on servers, `predis` locally and in CI (decision 31). |
| Object storage | Uploaded files and generated documents | Private; reached only through `FileStorage` and short-lived signed URLs (decision 60). The code speaks only the S3 API: SeaweedFS locally (decision 58), DigitalOcean Spaces or AWS S3 on servers. |
| Gotenberg | Turns HTML into PDF with Chromium | Its own container, so bulk report cards cannot starve the API. Version 8, JavaScript off, and Chromium may load nothing from the network; images go into the page as data (decision 71). Templates are Twig in its sandbox (decision 69). |
| ClamAV | Scans each uploaded file | Behind the `VirusScanner` contract (`clamd`, INSTREAM over TCP). The `skip` driver is allowed only in `local` and `testing` (decision 59). |

## 4. How a normal request flows

1. The browser calls `https://stmarys.vidyamesh.in/api/v1/students`.
2. Caddy forwards it to an API worker.
3. Middleware runs in this order: assign the request ID (`X-Request-Id`) → resolve the tenant from the host and set the tenant context in PHP and on the database session (`ResolveTenant`) → authenticate the user (`auth:sanctum`) → check the user's membership in that school, the device and idle limits, and add the user to the context (`member`) → rate limit where the route asks for it.
4. The controller validates input with a Form Request and checks a permission or Policy. The permission resolver works out the person's permissions once per request (decision 47).
5. An Action or Service does the work through Eloquent models. Model scopes and row-level security both limit every query to the tenant.
6. An API Resource shapes the JSON response.
7. Events raised by the Action are handled by listeners, most of which dispatch queued jobs (send a message, post to the books). Audit entries are written in the same request by `AuditLogger` (decision 57).
8. At the end of the request the tenant settings are cleared.

## 5. How a heavy task flows

Example: generating 1,200 report cards.

1. The API creates a `batch_runs` row (who, what, how many) and dispatches one job per student to the `pdf` queue. It returns the batch ID immediately.
2. Each job restores the tenant context it was dispatched with, renders HTML from the template, asks Gotenberg for the PDF, stores it in object storage, and updates the batch progress.
3. The screen shows progress through Reverb (or polling) and offers the download when the batch finishes.
4. A failed job retries with a delay; after the last retry it is recorded against the batch so the user sees exactly which students failed and can retry them.

Imports, exports, bulk messages, payroll, and promotion follow the same pattern.

Not built yet: `batch_runs` and bulk PDF output arrive with the first document issued in bulk, ID cards in Phase 2 (decision 71). Bulk messages already work this way without `batch_runs`: one `message_batches` row and one queued job per person (decision 65).

## 6. Queues

| Queue | Used for | Why it is separate |
|---|---|---|
| `critical` | Urgent and emergency messages, payment webhooks, accounting postings | Must never wait behind bulk work |
| `default` | Ordinary side effects, virus scans | |
| `messaging` | Normal-priority messages on every channel (in-app, push, email, SMS, WhatsApp, voice) | Bulk sends are throttled per provider |
| `pdf` | Document generation | Limited by Gotenberg's capacity |
| `imports` | Reading, checking and running imports; exports above 1,000 rows later | Long, memory-heavy |
| `reports` | Scheduled and heavy reports | Can run on a read replica later |

In use today: `critical`, `messaging`, `imports` and `default`. The others start with the work they carry. Sign-in codes, password resets and lockout notices are sent during the request through the channel drivers, outside the school pipeline (decision 66). Audit entries are written in the request, not queued.

On the Lite profile one Horizon process runs all queues with a fixed number of workers for each. On larger profiles each queue can have its own servers. Locally: `php artisan queue:work --queue=critical,messaging,imports,default`.

## 7. Reliability rules

- **Idempotency.** Payment webhooks, offline attendance submissions, and any request a phone might retry carry an idempotency key. Processing the same key twice has no further effect.
- **Outbox for money.** A receipt and its journal entry are written in the same database transaction. Messages about the receipt are dispatched only after the transaction commits.
- **Timeouts and retries** on every external call, with a circuit breaker per provider so a failing SMS provider does not fill the queue with retries.
- **Fallbacks.** A failed message, or one with no delivery receipt within the channel's wait, falls to the next channel in its category's order (`messaging:check-receipts`, every minute; decision 65). Socket failure falls back to polling. Gateway webhook failure is caught by the nightly re-check job.
- **No business data in Redis only.**

## 8. Environments

| Environment | Purpose | Data |
|---|---|---|
| Local | PHP and Node on the developer's machine (`php artisan serve`, `npm run dev`); Docker Compose for PostgreSQL 16, Redis 7, Gotenberg 8, Mailpit for email, and SeaweedFS for storage (decision 58). Queue worker, scheduler and Reverb are started by hand when needed. ClamAV is not run; the `skip` scanner is used (decision 59). | Seeded demo data (`php artisan db:seed`) |
| CI | Tests on every push: Pest on the PostgreSQL database `vidyamesh_test` with the real database roles, never SQLite; Playwright journeys on their own database `vidyamesh_e2e` and port 8010 (decision 53) | Emptied before each test (decision 35); demo data reloaded before each e2e run |
| Staging | Review before release; demo to schools | Seeded demo data, fake messaging and payments |
| Production | Real schools | Real data, in India |

Staging and production do not exist yet: the provider is chosen after the system runs locally as expected (decision 28).

External providers always have a fake driver, so local, CI, and staging never send a real message or take a real payment. The fake SMS, WhatsApp and voice driver, and the `fake` push driver, are refused in production (decisions 65, 67).

## 9. Observability

- Errors from the backend and the browser go to Sentry, tagged with organization and school (never with personal data). The Sentry package is installed and off until there is a server.
- Structured JSON logs with a request ID that is also returned to the client, so a support ticket can be matched to a log line. The server takes or makes `X-Request-Id` and puts it on every log line; the web app sends one with every call.
- Horizon for queue depth and failures; slow query logging in PostgreSQL.
- `GET /api/v1/health` checks the database and Redis, outside any tenant, and is shown on the status page. Storage and a queue heartbeat are added to it with the first deploy; an external uptime monitor calls it.
- An audit log for business actions is separate from technical logs: one `audit_logs` table, partitioned by month and append-only (decision 57). Sign-ins stay in `login_events`.
