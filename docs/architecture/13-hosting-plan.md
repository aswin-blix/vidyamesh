# 13 – Hosting Plan

Phase 0 deliverable 13. Where Vidyamesh runs first, what it costs, how it is backed up, and when to move up.

> Prices are estimates from public price lists checked in December 2026. Confirm them, and the availability of each service in the Indian region, when the account is opened.

## 1. Choice

**Lite profile on DigitalOcean, Bangalore region (BLR1).**

Why this provider for the start:
- A 4 vCPU / 8 GB server at a fixed monthly price
- Object storage, managed PostgreSQL, and load balancers are offered by the same provider, so growing does not mean migrating
- Data stays in India

The code does not depend on the provider. Storage uses the S3 API, the database is plain PostgreSQL, and everything runs in Docker, so moving to AWS Mumbai later is a deployment change, not a rewrite.

## 2. What runs on the server

One server, Docker Compose, one image for all PHP processes.

| Container | Purpose | Memory budget |
|---|---|---|
| `caddy` | HTTPS, static files, reverse proxy | 0.1 GB |
| `api` | PHP-FPM, about 12 workers | 1.2 GB |
| `horizon` | Queue workers, about 8 across all queues | 0.9 GB |
| `scheduler` | Starts recurring jobs | 0.1 GB |
| `reverb` | WebSockets | 0.2 GB |
| `postgres` | Database | 2.5 GB |
| `redis` | Cache, queues, sessions | 0.5 GB |
| `gotenberg` | PDF rendering, 2 at a time | 1.0 GB (hard limit) |
| Operating system and headroom | | 1.5 GB |
| **Total** | | **8 GB** |

Every container has a memory limit, so a burst of PDF work cannot take memory from the database.

Network rules: only ports 80 and 443 are open to the internet. SSH is key-only and limited to known addresses. PostgreSQL and Redis listen only inside the Docker network.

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
3. On the server: pull images → run migrations → restart `api`, `horizon`, `scheduler`, `reverb` one after another → call the health endpoint.
4. If the health check fails, the previous image tag is started again. Migrations are written to be backward compatible for one release, so rolling back the code does not need a database rollback.
5. Horizon is told to finish its current jobs before restarting, so no job is cut off.

On one server a deploy causes a few seconds in which requests wait. Production deploys happen outside school hours (before 7 am or after 6 pm IST). Zero-downtime deploys arrive with the second app server in the Standard profile.

## 6. Security of the server

- Automatic security updates for the operating system; images rebuilt weekly for base-image fixes
- Secrets in an environment file readable only by the deploy user; never in the repository
- Separate database roles for migrations, the application, and the platform console (document 03)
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

## 9. To do in Phase 1a

- [ ] Open the provider account and create the production and staging servers
- [ ] Move `vidyamesh.in` DNS to Cloudflare; wildcard record and certificate
- [ ] Docker Compose files, Caddy configuration, PostgreSQL roles and tuning
- [ ] pgBackRest to object storage; first restore drill recorded
- [ ] GitHub Actions deploy pipeline with health check and rollback
- [ ] Sentry, uptime monitor, log shipping
- [ ] Runbooks: deploy, rollback, restore, rotate secrets
