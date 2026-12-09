# 06 – Folder Structure

Phase 0 deliverable 6. Where code lives, and the rules that keep modules separate.

_Updated 05/12/2026 to match the code at the end of Phase 1b M3 part A, and decisions 30, 32, 37 and 72. Folders marked **(planned)** do not exist yet; they are created by the phase that first needs them._

## 1. Repository

One Laravel project at the repository root. The Vue app lives in `resources/js` and is built by Laravel's Vite plugin (decision 30). Vue still reaches the server only through `/api/v1`: there are no Blade pages apart from the single HTML shell, and no Inertia.

```
vidyamesh/
├── app/                     Laravel application code (Section 2)
├── bootstrap/               providers.php lists every platform service provider
├── config/                  Laravel config, plus documents, features, files, identity, messaging, tenancy
├── database/                Migrations and seeders
├── lang/                    Server-side strings (en; ta and hi for message wording and tenancy)
├── resources/
│   ├── js/                  The Vue app (Section 3)
│   ├── views/app.blade.php  The one HTML shell; Vue Router decides the screen
│   └── documents/           (planned) Default document templates, one folder per document type
├── routes/                  api.php, web.php, console.php
├── tests/                   Pest and Playwright (Section 4)
├── infra/                   Docker service files and check scripts (Section 5)
├── docs/                    Specification, plan, progress, decisions, architecture
├── .github/workflows/       ci.yml
├── compose.yaml             Local services
├── CLAUDE.md                Working conventions
└── README.md                Setup and demo sign-ins
```

`android/` and `ios/` (Capacitor) are added at the root with the mobile app in Phase 3.

## 2. Server

```
app/
├── Platform/                    Shared foundations used by every module
│   ├── Tenancy/                 TenantContext, ResolveTenant middleware, DomainResolver, tenancy traits,
│   │                            TenantSchema (tenantTable, platformTable), Partitions, TenantCache,
│   │                            queue context hook and SchoolFanOut
│   ├── Identity/                Login, OTP, password reset, 2FA, sessions and tokens, memberships,
│   │                            support sessions on the school's address (decision 76)
│   │   └── Store/               The only code that reads and writes users, devices, tokens and
│   │                            login events, on the platform connection (decision 37): UserDirectory,
│   │                            DeviceRegistry, LoginJournal; Impersonations (support sessions)
│   ├── Access/                  Scopes, roles, permissions, PermissionResolver, role templates, base Policy
│   ├── Audit/                   AuditLogger, audit subjects, the Auditable concern
│   ├── Sequences/               Number series
│   ├── Files/                   FileStorage (the only code that reaches the bucket), file categories,
│   │   └── Scanning/            VirusScanner contract with ClamAV and skip drivers (decision 59)
│   ├── Approvals/               Approval workflow engine
│   ├── CustomFields/            Custom field definitions and values
│   ├── Messaging/               Pipeline, templates, preferences, credit wallets
│   │   ├── Drivers/             Channel drivers: in-app, email, FCM push, fake (SMS, WhatsApp, voice)
│   │   └── Realtime/            Reverb channel authorisation (PersonalChannel)
│   ├── Documents/               Document types, templates, issued documents, verification
│   │   └── Rendering/           Twig sandbox, filters, amounts in words, Gotenberg client
│   ├── Plans/                   Plan feature catalogue, Entitlements (what the current plan allows),
│   │                            the organization's own subscription page (decision 73)
│   ├── Modules/                 Module switches (decision 80): the module registry, which modules
│   │                            are on for a school, the route gate, the provider modules extend
│   ├── System/                  Health check, feature flags sent to the screen
│   ├── Console/                 Super Admin console (decision 72): organizations, schools, domains,
│   │   │                        plans and subscriptions, sign-ups, implementation tracker, starting
│   │   │                        and ending support sessions (decision 76), dashboard. Platform connection.
│   │   ├── Subscriptions/       Plan editing, subscription lifecycle, feature overrides (decision 73)
│   │   ├── SignUps/             Public sign-up, verification, documents, approval (decision 74)
│   │   ├── Implementation/      Go-live checklist per school; checklist.php mirrors document 16 (decision 75);
│   │   │                        GoLiveChecks, the registry modules add their automatic checks to (decision 79)
│   │   └── Dashboard/           The console's home page figures and the nightly message summary (decision 77)
│   ├── Imports/                 Import and export framework (decision 84)
│   ├── Search/                  Search across the school (decision 99): sources modules declare, SearchHit,
│   │                            the search endpoint
│   └── Batches/                 (planned) Progress tracking for bulk jobs
│
├── Modules/                     One folder per business module. Built: SchoolSetup (profile, branding, legal
│                                entities and bank accounts, academic years and structure, calendar, decisions 78-89),
│                                Students (profile, admission, class lists, medical details and documents, decisions 90-95;
│                                plan_features.php declares its part full_aadhaar and Support/AadhaarNumber checks the
│                                number, decision 96; Support/StudentList filters the list and its export, decision 97;
│                                Imports/StudentImporter and Models/Scopes/NotCancelled, decision 104; Approvals/CorrectionHandler
│                                applies an approved correction, decision 98; Search/StudentSearch, decision 99;
│                                Actions/ChangeStudentStatus, leaving and re-admission, decision 106; Actions/TransferCertificates,
│                                Support/TransferCertificateData and Approvals/TransferCertificateHandler and TcCancellationHandler,
│                                the TC, decision 107; Actions/PromoteStudents and Http/Controllers/PromotionController, promotion
│                                into the next year, decision 108; Actions/PrintRegisters, Support/AdmissionRegisterData and
│                                TcRegisterData, the registers, decision 109), Guardians (guardians, links, siblings, the family view and pickup
│                                persons, decisions 94 and 95; Contracts/StudentGuardians, decision 104), Staff (the staff record, departments and designations,
│                                decision 100; Support/UsualLists; Imports/StaffImporter, Models/Scopes/NotCancelledStaff, decision 105; Contracts/TeachingScope, what a signed-in teacher teaches,
│                                decision 103), Books (each legal entity's books: Models, the chart template,
│                                Actions/SetUpBooks, FiscalYears, SaveAccount, LockPeriods, Posting/Journal and Line, the
│                                only writer of the journal, decision 110; Contracts/Postings and Contracts/Posting (the
│                                events other modules post), Posting/BookPostings, Lines and Rules (one per event, a
│                                method per basis), decision 115), Fees (fee groups and heads,
│                                Actions/SaveFeeGroup, SaveFeeHead, AddUsualFeeHeads, Support/UsualFeeHeads,
│                                decision 111; fee structures: Actions/SaveFeeStructure, StructureInstallments,
│                                ApproveFeeStructure, Structures/Applicability, Schedule and StructureGuard,
│                                Approvals/FeeStructureHandler, decision 112; each student's fees: Plans/FeePlans (the
│                                only writer of plans), PlanCharges, EnrollmentFacts, Listeners/FollowEnrollment,
│                                Actions/SaveFeeOption, decision 113; concessions and late fee rules:
│                                Actions/SaveConcessionType, GiveConcession, SaveLateFeeRule, Approvals/ConcessionHandler,
│                                Support/LateFees, decision 114). Planned: Attendance, Accounting,
│                                Communication, Academics, Homework, Examinations, Admissions, Transport,
│                                Hostel, Library, Inventory, Payroll, FrontOffice, PrePrimary, Reports, Website
│
├── Integrations/                (planned) Adapters for outside services that are not part of a platform
│                                engine: Payments, Biometric, Gps. Messaging channel drivers, the Gotenberg
│                                client and the virus scanner live inside their engine (above).
│
├── Support/                     Small helpers: Phone, HasPublicId (ULID public IDs)
└── Providers/                   AppServiceProvider
```

### Inside a platform engine

Each engine under `app/Platform/<Engine>/` has a service provider (registered in `bootstrap/providers.php`), a `permissions.php` if it guards anything, and the folders it needs from this list: `Actions`, `Concerns`, `Contracts`, `Enums`, `Events`, `Exceptions`, `Http/Controllers`, `Http/Requests`, `Http/Resources`, `Jobs`, `Listeners`, `Models`, `Policies`. Its public entry point is one class named after the engine (`Approvals`, `CustomFields`, `Messaging`, `Documents`, `Sequences`, `FileStorage`), plus small definition classes that modules register in their own providers (`WorkflowDefinition`, `CustomFieldEntity`, `TemplateDefinition`, `DocumentType`, `FileCategory`, `SeriesDefinition`).

### Inside a business module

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
├── FeesServiceProvider.php   Extends `ModuleServiceProvider`; in `declarations()` registers routes, file categories, message templates, document types,
│                             workflows and custom field entities with the platform engines
├── module.php           The module's key, core or optional, and what it requires and works with (decision 80)
├── routes.php           Loaded only by the provider's `routes()`, which puts it behind `module:<key>`
├── plan_features.php    Limits, and parts of the module a school can switch (decision 73, 80)
└── permissions.php      The permissions this module defines (feeds the matrix and the role templates)
```

### Database

```
database/
├── migrations/          All migrations, named with the area: 2026_12_05_000000_tenancy_create_organizations_and_schools_tables.php
└── seeders/
    ├── DatabaseSeeder.php   Runs the demo data, in the local environment only
    │                        (it syncs permissions and role templates first; elsewhere run php artisan access:sync)
    └── Demo/                Demo trust with two schools and its people (DemoIdentitySeeder)
```

Tables are created with `TenantSchema::tenantTable()` or `platformTable()`, never `Schema::create`, except the few listed in the architecture test (queue tables, organizations and schools, users and memberships, role tables).

### Routes

All HTTP routes are in `routes/api.php` under `/api/v1`, grouped by area. Public routes (health, document verification, and later the admission form, pay-by-link and webhooks) sit in the same file outside the signed-in group. Super Admin routes are under `/api/v1/platform/*` and need platform permissions, which only exist on the `admin` host. `routes/web.php` returns the HTML shell for every other address. `routes/console.php` holds scheduled commands. A business module's routes are not there: they are in the module's own `routes.php`, loaded by its provider behind `module:<key>` (decision 80). A test refuses a module route anywhere else.

### Module boundary rules

Checked by `tests/Arch` where marked ✓; the rest are review rules until business modules exist.

1. A module may **read** another module's models through relationships. ✓ Between business modules only a core module's `Models`, and the `Enums` their attributes are cast to (decision 113), are read this way. A core module's `Contracts` and `Events` may be used without the manifest naming it, since it is always on (decision 116).
2. A module may **change** another module's data only by calling that module's Actions or Contracts, or by raising an event the other module listens to. `Library` does not create fee rows; it calls `Fees\Contracts\ChargePoster`.
3. ✓ `Platform/*` never depends on `Modules/*`.
3a. ✓ A module never registers routes, listeners or scheduled work itself; only through `ModuleServiceProvider` (decision 80). It uses another module only if its `module.php` names it, through that module's `Contracts` and `Events`.
4. ✓ `Integrations/*` never depends on `Platform` or `Modules`.
5. Controllers contain no business logic and never touch models directly except through an Action or a query class.
6. ✓ Only `Platform/Console`, `Platform/Identity/Store`, `DomainResolver` and `SchoolFanOut` may use the platform database connection (decisions 32, 37). No application code uses the owner connection.
7. ✓ No `withoutGlobalScopes`; raw SQL and `DB::table` only in `Platform/Tenancy/Database`.
8. ✓ Only `FileStorage` reaches the bucket (decision 60).
9. ✓ Business modules use `TenantCache`, never the `Cache` facade.
10. ✓ Every model with a tenancy trait implements `TenantOwnedModel`.
11. Modules depend on each other only in the directions shown in document 05. A cycle fails the build (test added with the second module).

## 3. Web app

```
resources/js/
├── main.js
├── App.vue
├── api/                         One file per area; the only place HTTP calls are made
│   ├── client.js                Axios instance: session, X-School, request ID, retries, error messages
│   ├── auth.js, access.js, approvals.js, audit.js, console.js, customFields.js,
│   └── documents.js, files.js, messaging.js, system.js
├── app/                         App shell
│   ├── layouts/                 AppLayout (signed-in pages are its children)
│   ├── shell/                   SideNav, AppBreadcrumbs, PlaceSwitcher, ProfileMenu, NotificationBell
│   ├── navigation.js            Menu built from route meta (nav, permission, feature)
│   └── places.js                Schools and organizations the person can move between
├── components/                  Shared component library (gallery at /dev/components, local only)
│   ├── data/                    DataTable, PaginationBar
│   ├── form/                    TextField, SelectField, DateField, InrField, FileUploader,
│   │                            CustomFieldInputs, FormErrors
│   ├── feedback/                LoadingState, EmptyState, ErrorState, NoPermission, ConfirmDialog
│   ├── layout/                  PageHeader, StatCard, AppModal, AppDrawer, AppTabs
│   ├── ui/                      AppIcon, AppDropdown
│   └── charts/                  ChartWrapper (loads ApexCharts only when shown)
├── directives/                  v-can
├── pages/                       Screens of the platform areas, one folder per area:
│                                auth, account, access, approvals, audit, messaging, settings,
│                                billing (the organization's subscription), console (Super Admin),
│                                public (document verification), dev, imports (Import data and one import's steps,
│                                decision 104)
├── modules/                     One folder per business module, lazy-loaded:
│   ├── school-setup/            pages/SchoolProfilePage, pages/LegalEntitiesPage, components/BrandingPicture, components/UsualPicker (built)
│   ├── students/                pages/StudentsPage, StudentPage, StudentFormPage, ClassListsPage, SectionListPage, BatchListPage,
│                                components/StudentPhoto, EnrollmentCard, MedicalCard, DocumentsCard, LeavingCard, TcCard, students.js (the profile's
│                                choices), pages/TransferCertificatesPage (the TC register), pages/PromotionPage (year-end
│                                promotion) and PromotionSectionPage, pages/RegistersPage (built, decisions 90, 92, 95, 106, 107, 108, 109)
│   ├── staff/                   pages/StaffListPage, StaffMemberPage, StaffFormPage, StaffListsPage (departments and
│   │                            designations), components/StaffRecordsCards (qualifications and documents), StaffFinancialCard
│   │                            (PAN and bank), StaffSignInCard, TeachingPage (class teachers, subjects, batches, workload),
│   │                            MyStaffRecordPage (decision 103), staff.js
│   │                            (choices, mobile format) (decisions 100 to 102)
│   ├── guardians/               pages/GuardiansPage, GuardianPage (the family view), components/StudentFamilyCards (guardians,
│                                pickup persons and siblings on the student's page), GuardianFields, LinkFields, guardians.js
│                                (the choices) (built, decisions 94, 95)
│   ├── books/                   pages/BooksPage (each entity's books, years and months, locking a month) and
│                                ChartOfAccountsPage (built, decision 110); calls go through api/accounting.js
│   └── fees/                    pages/FeeHeadsPage, FeeStructuresPage, FeeStructurePage (decisions 111, 112),
│                                StudentFeesPage and StudentFeePage (each student's fees, decision 113),
│                                components/AppliesToFields, appliesTo.js; calls go through api/fees.js
├── portals/                     (planned) Parent, student and teacher mobile-first screens
├── offline/                     (planned) Offline queue, sync, idempotency keys
├── router/index.js              Routes with meta (title, parent, nav, permission, feature) and guards
├── stores/                      Pinia: session (me, permissions, features), ui
├── i18n/locales/                en.js, ta.js, hi.js (same keys; checked by npm run i18n:check). English ships with the first page; Tamil and Hindi load when chosen (decision 123)
├── styles/                      SCSS: tokens, Bootstrap overrides, self-hosted fonts (decision 49)
└── utils/                       format (INR, dates), notify, confirm, focusTrap, realtime (Reverb client), download
                                 (saves a file the server sent, decision 97)
```

### Web app rules

1. Components never import Axios. They call functions in `resources/js/api`.
2. Pages are loaded only when the user navigates to them.
3. Menu entries, route guards and `v-can` all read the same permission list from `GET /me`. Hiding a button is a convenience; the server still decides.
4. No user-facing text is written in a component; it comes from vue-i18n, in all three languages.
5. Shared logic goes in plain helper modules under `utils`, not mixins.
6. Pinia holds only state that several screens share. A page's own list and form state stay in the page.
7. Unfinished features are hidden behind a flag: route meta `feature`, or `session.feature('name')`.

## 4. Tests

```
tests/
├── Arch/                Architecture rules (ArchTest, BannedCallsTest)
├── Isolation/           Tenant isolation suite: row-level security, model scopes, requests, queue and cache
├── Feature/<Area>/      Access, Approvals, Audit, Console, CustomFields, Documents, Files, Identity,
│                        Messaging, Sequences, System, Tenancy; later one folder per module
├── Unit/                Pure logic, when a class needs no database
├── Support/             Fixtures and fakes: IdentityFixtures, Browser (cookie jar), RecordingDriver,
│                        RecordingGotenberg, PdfFonts, FakeDns
└── e2e/                 Playwright journeys (decision 53), with support/ for setup and helpers
```

Tests run on PostgreSQL (`vidyamesh_test`) with the real database roles, never SQLite.

## 5. Infrastructure

```
compose.yaml             PostgreSQL 16, Redis 7, Gotenberg 8, Mailpit, SeaweedFS (decision 58)
infra/
├── docker/
│   ├── postgres/init/   Creates the owner, app and platform roles and the test databases
│   └── seaweedfs/       S3 settings for the local bucket
└── scripts/             check-bundle-size.mjs, check-i18n.mjs
```

Server images, Caddy, compose files for staging and production, and deploy, backup and restore scripts are added with the first deploy, once the hosting provider is chosen (decision 28).

## 6. Documentation

```
docs/
├── SPEC.md              What to build (the product owner's specification)
├── PLAN.md              Phases, milestones and exit criteria
├── PROGRESS.md          Where we are, test results, what building each milestone found
├── DECISIONS.md         Every decision and deviation, with the reason
└── architecture/        Phase 0 documents, numbered by deliverable
```

`docs/phases/` (per-phase design notes and demo scripts), `docs/runbooks/` (deploy, restore, incident, onboarding a school) and `docs/user/` (help content for schools) are added when there is something to put in them.
