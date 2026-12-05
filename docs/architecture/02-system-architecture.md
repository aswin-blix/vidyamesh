# 02 – System Architecture

Phase 0 deliverable 2. The parts of the system, how a request moves through them, and what runs where.

## 1. Style

Vidyamesh is a **modular monolith**: one Laravel application divided into modules with clear boundaries, plus one Vue application. This is a deliberate choice over microservices. A small team can run it on one server, a database transaction can span fees and accounting, and a module can still be split out later because the boundaries are enforced by tests.

Two supporting services run beside the monolith because they have very different resource needs: **Gotenberg** (PDF rendering) and **Reverb** (WebSockets).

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
    OBJ[(Object storage<br/>private bucket)]
    GB[Gotenberg<br/>PDF service]

    subgraph External["External services (each behind an adapter)"]
        PGW[Payment gateways<br/>Razorpay, Cashfree, PayU]
        SMS["SMS (DLT)"]
        WA[WhatsApp Business]
        VO[Voice / IVR]
        EM[Email<br/>Amazon SES]
        FCM[Push<br/>FCM / APNs]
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
    Q --> PG
    Q --> RD
    Q --> OBJ
    Q --> GB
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
| Vue SPA | All screens for every role | One build. Routes are lazy-loaded per module, so a parent's phone never downloads the accountant's screens. |
| Capacitor apps | The same SPA packaged for the stores | Adds push, secure token storage, camera, and offline storage. |
| Cloudflare | DNS, caching of static files, basic firewall | Free plan. API responses are not cached. |
| Caddy | HTTPS, serves the built SPA, forwards `/api` to PHP and `/app` to Reverb | Issues certificates automatically, including for custom domains. |
| API workers | Answer HTTP requests | Stateless. Anything slower than about a second is handed to a queue. |
| Queue workers (Horizon) | Messages, PDFs, imports, exports, postings, reports | Separate queues so one slow kind of work cannot block another (Section 6). |
| Scheduler | Starts recurring work | It only dispatches jobs; the workers do the work. |
| Reverb | Pushes live updates to open screens | The UI polls instead if the socket is unavailable. |
| PostgreSQL | All business data | Row-level security on every tenant table. |
| Redis | Cache, queues, sessions, rate limits, OTPs | Losing Redis must never lose business data. Anything that must survive is in PostgreSQL. |
| Object storage | Uploaded files and generated documents | Private; files are reached only through short-lived signed URLs. |
| Gotenberg | Turns HTML into PDF with Chromium | Its own container, so bulk report cards cannot starve the API. |

## 4. How a normal request flows

1. The browser calls `https://stmarys.vidyamesh.in/api/v1/students`.
2. Caddy forwards it to an API worker.
3. Middleware runs in this order: resolve the tenant from the host → authenticate the user → check the user's membership in that school → set the tenant context in PHP and on the database session → rate limit.
4. The controller validates input with a Form Request and calls a Policy.
5. An Action or Service does the work through Eloquent models. Model scopes and row-level security both limit every query to the tenant.
6. An API Resource shapes the JSON response.
7. Events raised by the Action are handled by listeners, most of which dispatch queued jobs (send a message, write the audit entry, post to the books).
8. At the end of the request the tenant settings are cleared.

## 5. How a heavy task flows

Example: generating 1,200 report cards.

1. The API creates a `batch_runs` row (who, what, how many) and dispatches one job per student to the `pdf` queue. It returns the batch ID immediately.
2. Each job restores the tenant context it was dispatched with, renders HTML from the template, asks Gotenberg for the PDF, stores it in object storage, and updates the batch progress.
3. The screen shows progress through Reverb (or polling) and offers the download when the batch finishes.
4. A failed job retries with a delay; after the last retry it is recorded against the batch so the user sees exactly which students failed and can retry them.

Imports, exports, bulk messages, payroll, and promotion follow the same pattern.

## 6. Queues

| Queue | Used for | Why it is separate |
|---|---|---|
| `critical` | OTPs, payment webhooks, accounting postings | Must never wait behind bulk work |
| `default` | Ordinary side effects, audit writes | |
| `messaging` | SMS, WhatsApp, voice, email, push | Bulk sends are throttled per provider |
| `pdf` | Document generation | Limited by Gotenberg's capacity |
| `imports` | Imports and exports | Long, memory-heavy |
| `reports` | Scheduled and heavy reports | Can run on a read replica later |

On the Lite profile one Horizon process runs all queues with a fixed number of workers for each. On larger profiles each queue can have its own servers.

## 7. Reliability rules

- **Idempotency.** Payment webhooks, offline attendance submissions, and any request a phone might retry carry an idempotency key. Processing the same key twice has no further effect.
- **Outbox for money.** A receipt and its journal entry are written in the same database transaction. Messages about the receipt are dispatched only after the transaction commits.
- **Timeouts and retries** on every external call, with a circuit breaker per provider so a failing SMS provider does not fill the queue with retries.
- **Fallbacks.** WhatsApp failure falls back to SMS, then voice. Socket failure falls back to polling. Gateway webhook failure is caught by the nightly re-check job.
- **No business data in Redis only.**

## 8. Environments

| Environment | Purpose | Data |
|---|---|---|
| Local | Development with Docker Compose (PostgreSQL, Redis, Gotenberg, Mailpit for email, MinIO for storage) | Seeded demo data |
| CI | Tests on every push | Fresh database per run |
| Staging | Review before release; demo to schools | Seeded demo data, fake messaging and payments |
| Production | Real schools | Real data, in India |

External providers always have a fake driver, so local, CI, and staging never send a real message or take a real payment.

## 9. Observability

- Errors from the backend and the browser go to Sentry, tagged with organization and school (never with personal data).
- Structured JSON logs with a request ID that is also returned to the client, so a support ticket can be matched to a log line.
- Horizon for queue depth and failures; slow query logging in PostgreSQL.
- `/up` health endpoint checking the database, Redis, storage, and queue heartbeat; an external uptime monitor calls it.
- An audit log for business actions is separate from technical logs (designed in batch 0B).
