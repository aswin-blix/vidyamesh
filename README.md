# Vidyamesh

A multi-tenant school ERP and SaaS platform for Indian schools, from a single small school to a trust with many campuses.

**Status:** Phase 0 (architecture). No application code yet. See [docs/PROGRESS.md](docs/PROGRESS.md).

## Documents

| Document | What it is |
|---|---|
| [docs/SPEC.md](docs/SPEC.md) | Master specification: what Vidyamesh must do |
| [docs/PLAN.md](docs/PLAN.md) | Delivery plan: phases, milestones, exit criteria |
| [docs/PROGRESS.md](docs/PROGRESS.md) | Current status |
| [docs/DECISIONS.md](docs/DECISIONS.md) | Decisions and their reasons |
| [docs/architecture/](docs/architecture/) | Phase 0 architecture documents |
| [CLAUDE.md](CLAUDE.md) | Working conventions for AI and human developers |

## Stack

Vue 3 (Options API) and Bootstrap 5 on the front end, wrapped with Capacitor for mobile. Laravel REST API on PHP 8.3+. PostgreSQL with row-level security, Redis, S3-compatible storage, and Gotenberg for PDFs. Details are in SPEC Section 3.

## Repository layout (from Phase 1a)

```
backend/    Laravel API
frontend/   Vue app, PWA, and Capacitor projects
infra/      Docker Compose, Caddy, deploy and backup scripts
docs/       Specification, plan, and architecture
```
