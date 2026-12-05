# 13 – Hosting Plan

Phase 0 deliverable 13. Where Vidyamesh runs first, what it costs, how it is backed up, and when to move up.

> Prices are estimates from public price lists checked in December 2026. Confirm them, and the availability of each service in the Indian region, when the account is opened.
>
> Updated 05/12/2026 to match decisions 28, 31, 58, 59, 60, 67, 68 and 71. **The provider is not chosen yet.** It is decided after the system runs locally as expected; until then there is no server, deploy pipeline or restore drill, and this document is the proposal (decision 28).

## 1. Choice

**Proposed: Lite profile on DigitalOcean, Bangalore region (BLR1).**

Why this provider for the start:
- A 4 vCPU / 8 GB server at a fixed monthly price
- Object storage, managed PostgreSQL, and load balancers are offered by the same provider, so growing does not mean migrating
- Data stays in India

The code does not depend on the provider. Storage uses only the S3 API (SeaweedFS locally, decision 58; DigitalOcean Spaces or AWS S3 on servers), the database is plain PostgreSQL, and everything runs in Docker, so moving to AWS Mumbai later is a deployment change, not a rewrite.

## 2. What runs on the server

One server, Docker Compose, one image for all PHP processes. The image uses the `phpredis` extension; `predis` is only for local development and CI (decision 31).

| Container | Purpose | Memory budget |
|---|---|---|
| `caddy` | HTTPS, static files, reverse proxy | 0.1 GB |
| `api` | PHP-FPM, about 12 workers | 1.2 GB |
| `horizon` | Queue workers, about 8 across all queues | 0.9 GB |
| `scheduler` | Starts recurring jobs (`partitions:ensure`, `files:prune`, `approvals:escalate`, `messaging:check-receipts` and the rest in `routes/console.php`) | 0.1 GB |
| `reverb` | WebSockets (decision 68) | 0.2 GB |
| `postgres` | Database | 2.5 GB |
| `redis` | Cache, queues, sessions | 0.5 GB |
| `gotenberg` | PDF rendering, 2 at a time. Version 8, started with JavaScript off and Chromium allowed to read only its own temporary files (decision 71) | 1.0 GB (hard limit) |
| `clamav` | Virus scan of uploads (`clamd`, INSTREAM over TCP). The `skip` scanner is refused on servers (decision 59) | 1.5 GB |
| Operating system and headroom | | 1.5 GB |
| **Total** | | **9.5 GB** |

The total is now above the 8 GB server. ClamAV was added after this plan was first costed (decision 59) and needs about 1.5 GB for its signatures. Before the first deploy, choose one: a 16 GB server, smaller budgets for the other containers, or ClamAV on a separate small server. The cost in Section 3 does not yet include this.

Every container has a memory limit, so a burst of PDF work cannot take memory from the database.

Network rules: only ports 80 and 443 are open to the internet. SSH is key-only and limited to known addresses. PostgreSQL, Redis, Gotenberg and ClamAV listen only inside the Docker network.

Database roles: `vidyamesh_owner` (migrations, `partitions:ensure`), `vidyamesh_app` and `vidyamesh_platform` (document 03, Section 5.1). On the server the owner role must not be a PostgreSQL superuser, unlike the local Docker default.

Addresses that must be allowed when a school's custom domain is verified: the bucket's CORS rules (for browser uploads; decision 60) and Reverb's allowed origins. Both cover `*.{base domain}` today.

## 3. Monthly cost estimate (Lite)

| Item | Estimate (USD) |
|---|---|
| Server, 4 vCPU / 8 GB / 160 GB SSD | 48 |
| Provider's weekly server snapshots | 10 |
| Object storage (files and database backups, first 250 GB) | 5 |
| Staging server, 2 vCPU / 4 GB | 24 |
| Cloudflare, Sentry, uptime monitor, GitHub Actions | 0 (free tiers) |
| Email through Amazon SES | 1–2 |
| **Total** | **about 90**, roughly ₹8,000 a month |

Without the staging server it is about $65. Not included: the domain, SMS, WhatsApp, and voice charges (these are paid from each school's credit wallet), app store fees (Google one-time $25, Apple $99 a year), and taxes.

## 4. Backups and recovery

| What | How | Kept for |
|---|---|---|
| Database, full | pgBackRest full backup weekly, differential daily, to object storage, encrypted | 35 days |
| Database, continuous | Write-ahead log archived to object storage every 5 minutes at most | 35 days |
| Uploaded files | Object storage versioning; a second bucket receives a daily copy | 35 days of versions |
| Server | Provider snapshot weekly | 4 weeks |
| Configuration and secrets | Encrypted copy outside the server | Current and previous |

**What this achieves on Lite:** at most about 5 minutes of data lost (RPO), and about 2 to 4 hours to rebuild on a new server (RTO). There is no automatic failover on one server; this is the accepted trade for the low cost.

**Restore drill, monthly:** a script restores last night's backup to the staging server, runs a consistency check (row counts, trial balance balances, a sample of files opens), and records the time taken in `docs/runbooks/`. A backup that has not been restored is not counted as a backup.

## 5. Deployments

1. A merge to `main` runs CI. If it passes, GitHub Actions builds the images and pushes them to the container registry.
2. Staging deploys automatically. Production deploys when a release is tagged.
3. On the server: pull images → run migrations (they switch to the owner role by themselves; decision 34) → `php artisan access:sync` (permission catalogue and default roles) → `php artisan files:prepare-bucket` (bucket and its CORS rules) → restart `api`, `horizon`, `scheduler`, `reverb` one after another → call the health endpoint (`/api/v1/health`).
4. If the health check fails, the previous image tag is started again. Migrations are written to be backward compatible for one release, so rolling back the code does not need a database rollback.
5. Horizon is told to finish its current jobs before restarting, so no job is cut off.

On one server a deploy causes a few seconds in which requests wait. Production deploys happen outside school hours (before 7 am or after 6 pm IST). Zero-downtime deploys arrive with the second app server in the Standard profile.

## 6. Security of the server

- Automatic security updates for the operating system; images rebuilt weekly for base-image fixes
- Secrets in an environment file readable only by the deploy user; never in the repository. This includes the Firebase service account key for push (decision 67) and the Reverb app secret.
- Separate database roles for migrations, the application, and the platform console and identity store (document 03); the owner role is not a superuser
- Cloudflare firewall rules and rate limiting in front; application rate limits behind
- Fail2ban on SSH; no password logins
- Logs shipped off the server and kept 180 days

## 7. When to move up

| Signal | Action |
|---|---|
| Database memory or disk above 70% for a week, or more than about 10 schools | Move PostgreSQL to a managed database with daily backups and standby (Standard profile) |
| API response times rising at 8–9 am | Add a second app server and a load balancer |
| PDF or message queues taking more than 10 minutes to clear | Move `horizon` and `gotenberg` to their own server |
| A paying school asks for an uptime commitment | Standard profile at the least; the 99.9% target does not apply to one server |
| Around 100 schools, or a school with 10,000 students | Plan the move to AWS Mumbai (Scale profile) |

**Standard profile, rough cost:** two app/worker servers, a managed PostgreSQL with standby, and a load balancer come to about $250–300 a month.

## 8. Alternatives considered

| Option | Verdict |
|---|---|
| AWS Lightsail, Mumbai | Good second choice. About $44 a month for 2 vCPU / 8 GB, so less CPU for a similar price, but INR billing and an easier later move to full AWS. Choose it if the company prefers one AWS account from the start. |
| Indian VPS hosts | Cheapest, with INR billing. Fewer managed services; check object storage, snapshots, and support quality first. |
| Full AWS from day one | Several times the cost with nothing to show for it at pilot size. |
| Shared hosting | Cannot run queue workers, WebSockets, or the PDF service. |
| Serverless PHP | More expensive at this size and awkward for WebSockets and PDFs. |

## 9. To do at the first deploy

Moved out of Phase 1a to a later "first deploy" task, after the provider is chosen (decision 28). Phase 1a and 1b are built and checked on local Docker.

- [ ] Choose the provider; open the account and create the production and staging servers
- [ ] Settle the memory budget with ClamAV (Section 2)
- [ ] Move `vidyamesh.in` DNS to Cloudflare; wildcard record and certificate
- [ ] Docker Compose files for servers, Caddy configuration (including the endpoint Caddy asks before issuing a certificate for a custom domain), PostgreSQL roles (owner not a superuser) and tuning
- [ ] Horizon, Reverb behind Caddy, ClamAV
- [ ] Production bucket (`files:prepare-bucket`) with versioning and the daily copy
- [ ] pgBackRest to object storage; first restore drill recorded
- [ ] GitHub Actions deploy pipeline with health check and rollback (needs a GitHub repository)
- [ ] Health check extended to storage and a queue heartbeat
- [ ] Sentry turned on, uptime monitor, log shipping
- [ ] Runbooks: deploy, rollback, restore, rotate secrets
