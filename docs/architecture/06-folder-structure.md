# 06 – Folder Structure

Phase 0 deliverable 6. Where code lives, and the rules that keep modules separate.

> **Changed on 05/12/2026 (decision 30):** the project is one Laravel application at the repository root. Read `backend/` below as the repository root, and `frontend/src/` as `resources/js/`. Frontend tests live in `tests/js/` and `tests/e2e/`; the Capacitor `android/` and `ios/` projects sit at the root. The module layout and every rule in this document are unchanged.

## 1. Repository

One repository, three top-level projects.

```
vidyamesh/
├── backend/                 Laravel API
├── frontend/                Vue app, PWA, Capacitor projects
├── infra/                   Docker, Caddy, deploy and backup scripts
├── docs/                    Specification, plan, architecture, user docs
├── .github/workflows/       CI and deploy pipelines
├── CLAUDE.md                Working conventions
└── README.md
```

## 2. Backend

```
backend/
├── app/
│   ├── Platform/                    Shared foundations used by every module
│   │   ├── Tenancy/                 TenantContext, middleware, traits, tenantTable() helper, job middleware
│   │   ├── Identity/                Users, memberships, login, OTP, 2FA, devices, impersonation
│   │   ├── Access/                  Scopes, roles, permissions, PermissionResolver, base Policy
│   │   ├── Approvals/               Approval workflow engine
│   │   ├── CustomFields/
│   │   ├── Documents/               Template engine, Gotenberg client, QR verification
│   │   ├── Messaging/               Pipeline, channel adapters, templates, credit wallet
│   │   ├── Imports/                 Import and export framework
│   │   ├── Sequences/               Number sequences
│   │   ├── Files/                   Storage service, signed URLs, virus-scan hook
│   │   ├── Audit/
│   │   ├── Batches/                 Progress tracking for bulk jobs
│   │   └── Console/                 Super Admin: organizations, plans, subscriptions, billing (platform connection)
│   │
│   ├── Modules/                     One folder per business module
│   │   ├── SchoolSetup/
│   │   ├── Students/
│   │   ├── Guardians/
│   │   ├── Staff/
│   │   ├── Attendance/
│   │   ├── Fees/
│   │   ├── Accounting/
│   │   ├── Communication/
│   │   ├── Academics/
│   │   ├── Homework/
│   │   ├── Examinations/
│   │   ├── Admissions/
│   │   ├── Transport/
│   │   ├── Hostel/
│   │   ├── Library/
│   │   ├── Inventory/
│   │   ├── Payroll/
│   │   ├── FrontOffice/
│   │   ├── PrePrimary/
│   │   ├── Reports/
│   │   └── Website/
│   │
│   ├── Integrations/                Adapters for outside services
│   │   ├── Payments/                Contracts + Razorpay, Cashfree, PayU, Fake
│   │   ├── Sms/                     Contracts + providers, Fake
│   │   ├── WhatsApp/
│   │   ├── Voice/
│   │   ├── Push/
│   │   ├── Biometric/
│   │   └── Gps/
│   │
│   ├── Support/                     Small helpers: Money, IndianFormat, Ulid, date helpers
│   └── Providers/
│
├── bootstrap/
├── config/
├── database/
│   ├── migrations/                  All migrations, named with the module: 2027_01_10_000000_fees_create_fee_heads_table.php
│   ├── factories/
│   └── seeders/
│       ├── Platform/                Master data, permissions, role templates, sample plans
│       └── Demo/                    Demo organization: 2 schools, ~600 students, a year of data
├── lang/
│   ├── en/
│   └── hi/
├── resources/
│   └── documents/                   Default HTML templates for receipts, TCs, report cards, ID cards
├── routes/
│   ├── api.php                      Loads each module's routes under /api/v1
│   ├── platform.php                 Super Admin routes (admin host only)
│   ├── public.php                   Admission form, pay-by-link, QR verify, webhooks
│   └── channels.php
├── storage/
└── tests/
    ├── Arch/                        Architecture rules (module boundaries, banned calls)
    ├── Isolation/                   Tenant isolation suite
    ├── Feature/<Module>/
    └── Unit/<Module>/
```

### Inside a module

Every module has the same shape, so anyone can find things without searching.

```
Modules/Fees/
├── Actions/             One class per use case: CollectPayment, CancelReceipt, GenerateDemands
├── Contracts/           Interfaces this module offers to others (e.g. ChargePoster)
├── Enums/
├── Events/
├── Listeners/
├── Jobs/
├── Models/
├── Policies/
├── Rules/               Validation rules
├── Services/            Longer-lived logic shared by actions: AllocationService, LateFeeCalculator
├── Http/
│   ├── Controllers/
│   ├── Requests/
│   └── Resources/
├── Imports/             Importers and exporters for this module
├── Reports/
├── routes.php
└── permissions.php      The permissions this module defines (feeds the matrix and the seeder)
```

### Module boundary rules (checked by `tests/Arch`)

1. A module may **read** another module's models through relationships.
2. A module may **change** another module's data only by calling that module's Actions or Contracts, or by raising an event the other module listens to. `Library` does not create fee rows; it calls `Fees\Contracts\ChargePoster`.
3. `Platform/*` never depends on `Modules/*`.
4. `Integrations/*` depends only on its own contracts and `Support`.
5. Controllers contain no business logic and never touch models directly except through an Action or a query class.
6. Only `Platform/Console` may use the platform database connection.
7. Modules depend on each other only in the directions shown in the module dependency diagram (batch 0B). A cycle fails the build.

## 3. Frontend

```
frontend/
├── public/
├── src/
│   ├── main.js
│   ├── App.vue
│   ├── api/                         One file per module; the only place HTTP calls are made
│   │   ├── client.js                Axios instance and interceptors (auth, X-School, errors, retry, request ID)
│   │   ├── auth.js
│   │   ├── students.js
│   │   └── fees.js
│   ├── app/                         App shell
│   │   ├── layouts/                 AppLayout, AuthLayout, PublicLayout, PortalLayout (parent/student)
│   │   ├── shell/                   Sidebar, TopBar, SchoolSwitcher, YearSwitcher, GlobalSearch, NotificationCenter
│   │   └── navigation.js            Menu built from module route meta and permissions
│   ├── components/                  Shared component library
│   │   ├── data/                    DataTable, Pagination, FilterBar, ColumnChooser, ExportButton
│   │   ├── form/                    TextField, SelectField, DateField, InrField, PhoneField, FileUploader, FormErrors
│   │   ├── feedback/                LoadingState, EmptyState, ErrorState, NoPermission, ConfirmDialog, ProgressTracker
│   │   ├── layout/                  PageHeader, Card, StatCard, Modal, Drawer, Tabs
│   │   └── charts/                  ChartWrapper
│   ├── directives/                  v-can
│   ├── modules/                     One folder per module, lazy-loaded
│   │   └── fees/
│   │       ├── pages/
│   │       ├── components/
│   │       ├── routes.js            Routes with meta: permission, breadcrumb, feature flag
│   │       └── store.js             Only if the module needs shared state
│   ├── portals/                     Parent, student, and teacher mobile-first screens
│   ├── router/                      Router setup and guards (auth, permission, feature flag)
│   ├── stores/                      Pinia: auth, tenant, academicYear, ui, notifications
│   ├── i18n/
│   │   ├── en/
│   │   └── hi/
│   ├── offline/                     Offline queue, sync, idempotency keys, local cache
│   ├── styles/                      SCSS: tokens, Bootstrap overrides, utilities
│   └── utils/                       format (INR, dates), validation, permissions, download
├── android/                         Capacitor Android project
├── ios/                             Capacitor iOS project
├── tests/
│   ├── unit/
│   └── e2e/                         Playwright journeys, one folder per module
├── capacitor.config.js
├── vite.config.js
└── package.json
```

### Frontend rules

1. Components never import Axios. They call functions in `src/api`.
2. A module's pages are loaded only when the user navigates to them.
3. Menu entries, route guards, and `v-can` all read the same permission list returned by the API at login. Hiding a button is a convenience; the server still decides.
4. No user-facing text is written in a component; it comes from `i18n`.
5. Shared logic goes in plain helper modules under `utils`, not mixins.
6. Pinia holds only state that several screens share. A page's own list and form state stay in the page.

## 4. Infrastructure

```
infra/
├── docker/
│   ├── php/                 Dockerfile for API, workers, scheduler, Reverb (one image, different commands)
│   ├── gotenberg/           Dockerfile adding Indic fonts
│   └── caddy/               Caddyfile
├── compose/
│   ├── compose.local.yml
│   ├── compose.staging.yml
│   └── compose.production.yml
├── postgres/                Tuning, role creation, pgBackRest configuration
└── scripts/                 deploy.sh, backup-check.sh, restore-drill.sh
```

## 5. Documentation

```
docs/
├── SPEC.md
├── PLAN.md
├── PROGRESS.md
├── DECISIONS.md
├── architecture/            Phase 0 documents, numbered by deliverable
├── phases/                  Per-phase design notes and demo scripts (from Phase 1a)
├── runbooks/                Deploy, restore, incident, onboarding a school
└── user/                    Help content for schools
```
