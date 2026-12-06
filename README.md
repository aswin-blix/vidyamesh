# Vidyamesh

A multi-tenant school management platform for Indian schools. One Laravel project: the API is Laravel, the web app is Vue 3 in `resources/js`.

- What to build: [docs/SPEC.md](docs/SPEC.md)
- Order of work: [docs/PLAN.md](docs/PLAN.md)
- Where we are: [docs/PROGRESS.md](docs/PROGRESS.md)
- Why things are the way they are: [docs/DECISIONS.md](docs/DECISIONS.md) and [docs/architecture/](docs/architecture/)

## Run it locally

You need PHP 8.3 or newer with the `pdo_pgsql` extension, Composer, Node 22 or newer, and Docker.

```sh
docker compose up -d --wait     # PostgreSQL, Redis, Gotenberg, Mailpit, SeaweedFS (files)
composer setup                  # installs packages, creates .env, migrates, makes the files bucket, builds the web app
php artisan serve               # http://localhost:8000
```

Each school has its own address. Locally these are `{school}.vidyamesh.localhost:8000`, the Super Admin console is `admin.vidyamesh.localhost:8000`, and the mobile app's API is `app.vidyamesh.localhost:8000` (with an `X-School` header); browsers send every `*.localhost` name to your own machine, so nothing needs to be set up.

While changing the web app, run `npm run dev` in a second terminal so pages reload as you edit.

Messages (the bell, emails, the fake SMS and WhatsApp driver) go through the queue. Run a worker and the scheduler in two more terminals; sign-in codes come first:

```sh
php artisan queue:work --queue=critical,messaging,imports,default
php artisan schedule:work
```

For live updates (the bell changes without waiting for its next check), set `BROADCAST_CONNECTION=reverb` in `.env` and run `php artisan reverb:start` in another terminal. Without it the bell checks every minute.

SMS, WhatsApp and calls cost credit. To try them locally, add some to a school, for example `php artisan messaging:topup sri-vidya-chennai sms 500 --note="Local testing"`. The fake driver writes each message to the log instead of sending it; a number ending in 0000 is treated as wrong, and one ending in 1111 never reports delivery.

### Sign in with the demo data

`php artisan db:seed` loads two trusts, three schools and seven people with their roles, three sample plans (Sri Vidya on Standard, paid until 31/03/2028, and Bharathi on a Basic trial), and Sri Vidya's two legal entities: the trust with two bank accounts, and its transport company with none yet (local only). After pulling new code, run `php artisan migrate` and `php artisan access:sync` to update the database, permissions and default roles; if the files bucket is missing, `php artisan files:prepare-bucket` makes it. Every password is `Vidyamesh-Demo-2027`.

| Person | Sign in at | Login | Membership |
|---|---|---|---|
| Priya Raghavan | `sri-vidya-chennai.vidyamesh.localhost:8000` | `9876543210` or `priya@srividya.example` | School Admin at Chennai (try **Manage roles**), Class Teacher at Madurai (try **Open**) |
| Divya Krishnan | `sri-vidya-chennai.vidyamesh.localhost:8000` | `divya@srividya.example` | Class Teacher at Chennai |
| Karthik Subramanian | `sri-vidya-chennai.vidyamesh.localhost:8000` | `karthik@srividya.example` | Accountant at Chennai |
| Ramesh Kumar | `sri-vidya-chennai.vidyamesh.localhost:8000` | `9123456780` | Parent; use **One-time code** |
| Lakshmi Narayanan | `sri-vidya-trust.vidyamesh.localhost:8000` | `lakshmi@srividya.example` | Group Admin of the trust |
| Arun Prakash | `bharathi-coimbatore.vidyamesh.localhost:8000` | `arun@bharathi.example` | Principal at another trust's school |
| Meena Iyer | `admin.vidyamesh.localhost:8000` | `meena@vidyamesh.example` | Super Admin; must set up two-step sign-in first |

No SMS provider is set up yet, so one-time codes (sign-in and sign-up) are written to `storage/logs/laravel.log`. Password reset, sign-up and welcome emails arrive in Mailpit.

To try the sign-up, open `app.vidyamesh.localhost:8000/sign-up`, fill in the form, and open the link from Mailpit. Uploaded documents are checked by the queue worker. Then approve the sign-up in the console (**Sign-ups**) as Meena; the welcome email in Mailpit has the new administrator's link to choose a password. Each school's go-live checklist is under **Implementation** in the console. The console's home page shows the platform's figures; message counts appear after `php artisan usage:summarise` (run each night by the scheduler). To see a school as one of its people would, use **Sign in as** next to the school on its organization's page in the console; the session opens in a new tab and shows under **Support sessions** in the console and at the school.

| Service | Local address |
|---|---|
| App and API | `http://{school}.vidyamesh.localhost:8000` (API under `/api/v1`) |
| System status page | http://localhost:8000/status |
| Health check | http://localhost:8000/api/v1/health |
| Mailpit (sent email) | http://localhost:58025 (SMTP on port 51025) |
| PostgreSQL | `localhost:55432`, password `secret`. Users: `vidyamesh_app` (the application), `vidyamesh_platform` (console), `vidyamesh_owner` (migrations) |
| Redis | `localhost:56379` |
| Gotenberg (PDF) | http://localhost:53000 |
| SeaweedFS (files, S3 API) | http://localhost:58333, access key `vidyamesh`, secret `vidyamesh-local-secret`. Uploads are not virus-scanned locally (`FILES_SCANNER=skip`); servers use ClamAV |
| Component gallery (local only) | `http://{school}.vidyamesh.localhost:8000/dev/components`, after signing in |

## Checks

```sh
composer lint       # code style (Pint)
composer analyse    # static analysis (Larastan, level 8)
composer test       # tests (Pest), on the PostgreSQL test database
npm run lint        # ESLint
npm run i18n:check  # English, Tamil and Hindi have the same keys
npm run build && npm run size   # build and bundle-size budget
npm run build && npm run e2e   # browser journeys (Playwright)
```

The browser tests start their own server on port 8010 with the `vidyamesh_e2e` database, which they reset each run; your development data is not touched. The first time, run `npx playwright install chromium`. If your PostgreSQL volume was created before this database existed, create it once with:

```sh
PGPASSWORD=secret psql -h 127.0.0.1 -p 55432 -U vidyamesh_owner -d vidyamesh -f infra/docker/postgres/init/03-e2e-database.sql
```

The same checks run on GitHub Actions (`.github/workflows/ci.yml`) on every push and pull request.
