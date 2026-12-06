# Vidyamesh

A multi-tenant school management platform for Indian schools. One Laravel project: the API is Laravel, the web app is Vue 3 in `resources/js`.

- What to build: [docs/SPEC.md](docs/SPEC.md)
- Order of work: [docs/PLAN.md](docs/PLAN.md)
- Where we are: [docs/PROGRESS.md](docs/PROGRESS.md)
- Why things are the way they are: [docs/DECISIONS.md](docs/DECISIONS.md) and [docs/architecture/](docs/architecture/)

## Run it locally

**The full guide is [docs/LOCAL_SETUP.md](docs/LOCAL_SETUP.md).** It covers what to install, first setup, the demo schools and people, what to try, updating after a pull, the local services, and common problems.

You need PHP 8.3 or newer (with `pdo_pgsql`, `intl`, `bcmath`, `gd`, `zip` and `sodium`), Composer, Node 22 or newer, and Docker. Quick start:

```sh
docker compose up -d --wait     # PostgreSQL, Redis, Gotenberg, Mailpit, SeaweedFS (files)
composer setup                  # installs packages, creates .env, migrates, makes the files bucket, builds the web app
php artisan db:seed             # demo trusts, schools, people and school setup (local only)
php artisan serve               # http://sri-vidya-chennai.vidyamesh.localhost:8000
```

Each school has its own address, `{school}.vidyamesh.localhost:8000`; the Super Admin console is `admin.vidyamesh.localhost:8000`. Every demo password is `Vidyamesh-Demo-2027`; the people and what each can do are in the guide. For emails, sign-in codes and other background work, also run `php artisan queue:work --queue=critical,messaging,imports,default`.

After pulling new code: `php artisan migrate`, then `php artisan access:sync`, then `npm run build`.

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

The browser tests start their own server on port 8010 with the `vidyamesh_e2e` database, which they reset each run. First-time steps and fixes are in [docs/LOCAL_SETUP.md](docs/LOCAL_SETUP.md). The same checks run on GitHub Actions (`.github/workflows/ci.yml`) on every push and pull request.
