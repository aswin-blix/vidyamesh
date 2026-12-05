# Vidyamesh

A multi-tenant school management platform for Indian schools. One Laravel project: the API is Laravel, the web app is Vue 3 in `resources/js`.

- What to build: [docs/SPEC.md](docs/SPEC.md)
- Order of work: [docs/PLAN.md](docs/PLAN.md)
- Where we are: [docs/PROGRESS.md](docs/PROGRESS.md)
- Why things are the way they are: [docs/DECISIONS.md](docs/DECISIONS.md) and [docs/architecture/](docs/architecture/)

## Run it locally

You need PHP 8.3 or newer with the `pdo_pgsql` extension, Composer, Node 22 or newer, and Docker.

```sh
docker compose up -d --wait     # PostgreSQL, Redis, Gotenberg, Mailpit
composer setup                  # installs packages, creates .env, migrates, builds the web app
php artisan serve               # http://localhost:8000
```

Each school has its own address. Locally these are `{school}.vidyamesh.localhost:8000`, and the console is `admin.vidyamesh.localhost:8000`; browsers send every `*.localhost` name to your own machine, so nothing needs to be set up.

While changing the web app, run `npm run dev` in a second terminal so pages reload as you edit.

### Sign in with the demo data

`php artisan db:seed` loads two trusts, three schools and five people (local only). Every password is `Vidyamesh-Demo-2027`.

| Person | Sign in at | Login | Membership |
|---|---|---|---|
| Priya Raghavan | `sri-vidya-chennai.vidyamesh.localhost:8000` | `9876543210` or `priya@srividya.example` | Staff at Chennai and Madurai (try **Open** to move between them) |
| Ramesh Kumar | `sri-vidya-chennai.vidyamesh.localhost:8000` | `9123456780` | Parent; use **One-time code** |
| Lakshmi Narayanan | `sri-vidya-trust.vidyamesh.localhost:8000` | `lakshmi@srividya.example` | Trust administrator |
| Arun Prakash | `bharathi-coimbatore.vidyamesh.localhost:8000` | `arun@bharathi.example` | Staff at another trust's school |
| Meena Iyer | `admin.vidyamesh.localhost:8000` | `meena@vidyamesh.example` | Platform team; must set up two-step sign-in first |

No SMS provider is set up yet, so one-time codes are written to `storage/logs/laravel.log`. Password reset emails arrive in Mailpit.

| Service | Local address |
|---|---|
| App and API | `http://{school}.vidyamesh.localhost:8000` (API under `/api/v1`) |
| System status page | http://localhost:8000/status |
| Health check | http://localhost:8000/api/v1/health |
| Mailpit (sent email) | http://localhost:58025 |
| PostgreSQL | `localhost:55432`, password `secret`. Users: `vidyamesh_app` (the application), `vidyamesh_platform` (console), `vidyamesh_owner` (migrations) |
| Redis | `localhost:56379` |
| Gotenberg (PDF) | http://localhost:53000 |

## Checks

```sh
composer lint       # code style (Pint)
composer analyse    # static analysis (Larastan, level 8)
composer test       # tests (Pest), on the PostgreSQL test database
npm run lint        # ESLint
npm run build && npm run size   # build and bundle-size budget
```

The same checks run in GitHub Actions on every pull request.
