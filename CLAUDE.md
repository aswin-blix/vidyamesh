# Vidyamesh – Working Conventions

Read `docs/SPEC.md` (what to build), `docs/PLAN.md` (order and exit criteria), and `docs/PROGRESS.md` (where we are) before starting work.

## Rules that are never broken

1. Build only the current phase in `docs/PLAN.md`. Stop for review at the end of each phase.
2. Nothing fake: no dead buttons, no hardcoded statistics. Hide unfinished features behind a feature flag.
3. Tenant and school IDs come from the server-side tenant context, never from the request body or query string.
4. Every tenant-owned table is created with the `tenantTable()` migration helper, so it gets `organization_id`, `school_id` where relevant, indexes, and RLS policies.
5. No `withoutGlobalScopes`, `DB::table`, or raw SQL outside the allow-listed classes. The architecture test enforces this.
6. Money is `NUMERIC(14,2)` in the database and `brick/money` in PHP. Never float.
7. Financial and academic records are never hard-deleted and posted documents are never edited. Reverse or cancel them.
8. No module writes fee rows or journal lines directly. Use the charge posting API and the accounting posting service.
9. Never edit a merged migration. Add a new one.
10. A new dependency or a deviation from the spec needs an entry in `docs/DECISIONS.md` first.
11. Never report work as done without the test output. Say plainly what is skipped or failing.

## Conventions

- **Backend:** thin controller → Form Request → Action or Service → Model. Policies for authorization, API Resources for output, Events and Listeners for side effects, Enums for statuses.
- **Frontend:** Vue Options API, in `resources/js`. API calls only in `resources/js/api/<module>.js`. Pinia for shared state only. Platform screens in `resources/js/pages/<area>/`; one folder per business module under `resources/js/modules/`. No mixins. Folder layout: `docs/architecture/06-folder-structure.md`.
- **Names:** `SchoolClass`, never `Class`. Tables are plural snake_case. Public IDs are ULIDs in a `ulid` column; internal keys are `BIGINT`.
- **Strings:** all user-facing text goes through vue-i18n or Laravel lang files.
- **Time:** store UTC, show IST. Attendance dates, due dates, and holidays are date-only.
- **Sample data:** realistic Indian names, addresses, phone numbers, and INR amounts.
- **Commits:** conventional commits, one branch per phase or module, merged to `main` after review.

## Commands

One Laravel project at the repository root; the Vue app is in `resources/js` (decision 30).

- Start services: `docker compose up -d --wait`
- Start the app: `php artisan serve` (and `npm run dev` while editing the web app)
- Backend checks: `composer lint`, `composer analyse`, `composer test`
- Frontend checks: `npm run lint`, `npm run i18n:check`, `npm run build && npm run size`
- Browser journeys: `npm run build && npm run e2e` (Playwright, own server on port 8010 and database `vidyamesh_e2e`; queued jobs run inside the request there)
- Fix code style: `vendor/bin/pint`

Tests run on the PostgreSQL database `vidyamesh_test`, never SQLite, with the real database roles.

## Tenancy in practice

- A tenant model: `class Student extends Model implements TenantOwnedModel { use BelongsToSchool; use HasPublicId; }` (or `BelongsToOrganization`).
- A tenant table: `TenantSchema::tenantTable('students', fn (Blueprint $t) => ...)`. A platform table: `TenantSchema::platformTable(...)`. Never `Schema::create`.
- Never set `organization_id` or `school_id` yourself; the context fills them.
- Dispatch jobs as a statement inside the context (`Job::dispatch(...);`), never as the return value of a closure.
- Tenant cache: `TenantCache`, not the `Cache` facade.
- Cross-tenant reads are only for `app/Platform/Console` actions, through the `platform` connection.
- Migrations run as the owner role automatically; application code runs as a role that cannot bypass row-level security.

## Identity in practice

- Global identity tables (`users`, `user_devices`, `personal_access_tokens`, `login_events`) are read and written only by `app/Platform/Identity/Store` (decision 37). Everything else asks `UserDirectory`.
- Signed-in routes use `auth:sanctum` then `member`. `member:personal` allows routes about the person themselves; `member:setup` lets platform staff in before two-step sign-in is on. Inside, the tenant context carries the user ID.
- The web app uses a session cookie on the school's own address; the mobile app uses a token on `app.{base}` plus the `X-School` header (decision 38).
- In tests, use `$this->browser($host)` for anything with a session: it keeps a cookie jar per browser. Plain `postJson` sends no cookies.
- Demo data: `php artisan db:seed` (local only). People, passwords and running it locally are in `docs/LOCAL_SETUP.md`.

## Screens in practice

- Signed-in pages are children of `AppLayout` in `resources/js/router/index.js`. Route meta drives the shell: `title` (i18n key), `parent` (breadcrumbs), `nav: { icon, order }` (menu), `permission`, `feature`.
- Build pages from `resources/js/components` (see the gallery at `/dev/components`): `DataTable` for lists, `AppDrawer`/`AppModal`, `confirmAction()` never `window.confirm`, `notifySuccess`/`notifyError`, `InrField` and `formatInr` for money, `DateField` for dates.
- An unfinished feature gets a flag in `config/features.php` (off) and the screen checks `session.feature('name')`.
- Every new string goes into `en.js`, `ta.js` and `hi.js`; `npm run i18n:check` fails otherwise.

## Files in practice

- Only `App\Platform\Files\FileStorage` touches the bucket (architecture test). A module declares what it accepts with `FileCategories::define(new FileCategory(key, types, maxBytes, uploadPermission, thumbnails))` in its provider.
- Upload: `POST /api/v1/files` gives a signed URL, the browser PUTs the bytes, `POST /api/v1/files/{id}/confirm` checks the real type and size. Then `FileStorage::attach($file, $record)`; the record's `view` policy decides who may download.
- Until a file is scanned clean, only its uploader can open it. Never store a file another way, and never build a path yourself.
- Tests use the real SeaweedFS bucket `vidyamesh-test`; `docker compose up -d --wait` must be running.

## Approvals in practice

- A module declares a workflow in its provider: `Approvals::define(new WorkflowDefinition(key, label, HandlerClass::class, [new StepDefinition('accountant'), new StepDefinition('principal', minAmount: '10000.00')], minAmount))`. Steps name role templates; each school can change them under `approvals.workflow.edit`.
- The subject model implements `ApprovalSubject` (`approvalFingerprint()`: the fields that must not change while it waits). Ask with `app(Approvals::class)->request($key, $subject, $title, $payload, $amount)`; amounts are decimal strings.
- Do the real work only in the handler's `approved()` / `rejected()`, never before. If no step applies, the request is approved at once and the handler runs.
- Turn on the `approvals` flag in `config/features.php` with the first workflow, and add a browser journey for it.

## Messaging in practice

- A module declares each message in its provider: `MessageTemplates::define(new TemplateDefinition(key, MessageCategory::Service, ['name', 'amount'], [Channel::InApp, Channel::Email, …]))`, with default wording in `lang/{en,ta,hi}/message_templates.php` under the key, per channel (`{{ name }}` placeholders). Add the name under `messaging.template_names` in `lang/en/messaging.php`.
- Send with `app(Messaging::class)->toUsers($userIds)` (or `toMembers($membershipIds)`, or `to($recipients)` for a module's own `MessageRecipient`; a guardian is `Recipients::find('guardian', $guardianId)`) `->about($record)->template($key, $variables)->send();` Never call a channel driver or `Mail` from a module.
- Transactional messages cannot be switched off; service and promotional ones can, per channel. Quiet hours hold everything but in-app unless the priority is `Emergency`.
- SMS, WhatsApp and calls are charged to the school's credit and need the school's approved provider template; without either, the pipeline skips the channel and logs why.
- Push goes with every in-app message, in the in-app wording; device tokens are set only through `DeviceRegistry`. Live updates use private channels named by school (`school.{school}.user.{user}`, public IDs) and authorised in `PersonalChannel`; a new channel kind needs the same check. Broadcast only IDs; screens fetch the record through the API.
- In tests, set the time (quiet hours, IST) and use `ChannelDrivers::use()` with a recording driver to see what was handed over; read results from the `messages` table.

## Documents in practice

- A module declares each document in its provider: `DocumentTypes::define(new DocumentType(key, label, [new DataField('student.name', 'Student name', 'Kavya Murugan'), …], resource_path('documents/<key>'), viewPermission, issuePermission, keepFile: true, paper: new Paper('A4')))`, with default templates `{en,ta,hi}.html` (and `style.css`) in that folder. `school` and `document` are built in; don't declare them.
- `school` holds the profile and the branding pictures' file IDs: `{{ school.board }}`, `{{ school.logo|image }}`, `{{ school.stamp|image }}` (decision 78).
- Issue inside the school's context, with the user set: `app(Documents::class)->generate($key, $subjectModel, $data, $number, $holderName, $language)`. Take the number from `Sequences::next()` in the same transaction. Never write `generated_documents` or the PDF yourself.
- Templates are Twig in a sandbox: `{{ field }}`, `{% if %}`, `{% for %}`, `{% set %}`, and the filters `inr`, `words`, `date`, `mask_aadhaar`, `qr`, `image`. Print Aadhaar only through `mask_aadhaar`. Put `{{ document.verification_url|qr }}` on anything someone may need to check.
- A wrong document is cancelled with a reason (`Documents::cancel`), never changed. A type whose cancellation is approved first sets `cancelledByModule: true` and cancels through its own workflow (the TC, decision 107). The PDF is served through `/api/v1/documents/{id}/pdf` after the type's view permission.
- Tests use the real Gotenberg (`docker compose up -d --wait`); bind `Tests\Support\RecordingGotenberg` to read the page that was drawn, and `PdfFonts::read()` to check which letters each embedded font drew.
- Turn on the `documents` flag with the first module that defines a document type, and add a browser journey for issuing it.

## Custom fields in practice

- An entity that takes custom fields: the model implements `HasCustomFieldValues` (`customFieldEntity()`), uses `HasCustomFields`, and its table has a nullable jsonb `custom_fields` column. Register it in the module's provider: `CustomFields::entity(new CustomFieldEntity('student', Student::class, 'students.title', viewPermission, editPermission, sensitivePermission))`. Turn on the `custom_fields` flag with the first one.
- Fill from a request with `$record->fillCustomFields($request->input('custom_fields', []))`, never by assigning the column: it keeps sensitive and removed fields the form did not show. Output with `$record->customFieldValues()`.
- To audit custom field changes, list `custom_fields` in `auditedFields()`; each field is logged separately and sensitive ones are hidden.
- In forms, use `<CustomFieldInputs v-model="form.custom_fields" :fields entity :errors />` with `fetchCustomFields(entity)`.

## Imports and exports in practice

- A module declares an importer in its provider: `Importers::define(new ImporterDefinition(key, label, ImporterClass::class, permission))`. The class implements `Importer`: `columns()` (`ImportColumn`s with a `ColumnType`; `total: true` on money columns), `customFieldEntity()`, `lookup()`, `check()` (errors and warnings; `$context->seen()` for duplicates within the file), `persist()` (one row, returns the record it made), `inUse()` and `undo()` (cancel, never hard-delete financial or academic records).
- Never read a spreadsheet or write `import_*` rows yourself; the engine (`Imports`) does template, mapping, dry run, error file, live run and rollback. Amounts arrive as decimal strings.
- A historical importer moves the number sequence forward in `persist()`.
- Export a list with `app(Exports::class)->download($what, $columns, $rows, 'xlsx'|'csv', $filter, personal: true|false)`; never build an Excel file another way. More than 1,000 rows is refused until queued exports exist.
- The import screens come with the first importer, with a browser journey. Tests use `Tests\Support\NoteImporter`; a test that defines an importer removes it afterwards.

## Console in practice

- The Super Admin console is the same app on the `admin` host (decision 72). Code lives in `app/Platform/Console` (controllers in `Console/Http`), routes under `/api/v1/platform/*`, screens in `resources/js/pages/console`.
- Read and write organizations, schools and domains only through the `platform` connection (`Organization::on('platform')`); find rows by `ulid` in the controller, not by route-model binding.
- Permissions are `platform.<resource>.<action>`; every change is audited, and a status change needs a reason.
- Sign-ups (decision 74) live in `app/Platform/Console/SignUps`: the public API answers only on the app host (`OnlyOnAppHost`), and the private link's key travels in `X-Signup-Key`. Approval is `SignUps::approve()`, which creates the organization, school and first administrator and starts the trial; never create them another way for a sign-up. Their documents are loose files: `FileStorage::startLooseUpload()` and the other `*Loose` methods, never a path built by hand.
- The go-live checklist (decision 75) is `app/Platform/Console/Implementation/checklist.php`, which mirrors document 16, Section 2: change both together. `ProvisionSchool` starts every school's rows; write them only through `ImplementationTracker` (a school's own setup wizard only through `markFromSetup()`, decision 82). A module that makes a go-live check from document 16, Section 3 possible adds that check: a class implementing `GoLiveCheck` (it runs in the school's context), declared with `GoLiveChecks::define('key', Class::class)` in its provider, with a label under `console.implementation.checks.<key>` in the three locales (decision 79).
- Support sessions (decision 76) are started and ended only through `app/Platform/Identity/Store/Impersonations`. A permission that must not be used on someone's behalf (moving money, exporting personal data, unmasked identifiers) is declared with `'impersonation' => false` in the module's `permissions.php`. A route that changes the person's own sign-in goes behind `not-impersonating`; anything else that must be refused checks `TenantContext::isImpersonated()` on the server.
- The console dashboard (decision 77) reads small platform tables live; a figure from a large tenant table (messages, later students or fees) is summarised nightly into a platform table, never counted across schools on each page load.
- DNS goes through `DnsLookup`; tests bind `Tests\Support\FakeDns`. In tests, `$this->signInToConsole($person, ['super_admin'])` gives two-step sign-in and a signed-in browser on the admin host.

## Modules in practice

- Every folder under `app/Modules` has a `module.php`: `['key' => 'transport', 'kind' => 'optional'|'core', 'requires' => ['fees'], 'works_with' => []]` (decision 80; the table is document 05, Section 5). Its provider extends `App\Platform\Modules\ModuleServiceProvider` and puts everything in `declarations()` (it cannot override `boot()`): routes and every engine definition. What is defined there belongs to the module, so the engines leave it out and refuse it (`ModuleOff`, 403 `module_off`) where the module is off.
- A module's routes go in its own `routes.php`, loaded with `$this->routes(__DIR__.'/routes.php')` in the provider, never in `routes/api.php`. That puts them behind `module:<key>`.
- An optional module is already a plan flag of the same key; do not declare it in `plan_features.php`. A part of a module that a school may switch by itself is a flag there marked `'school' => true`, and a permission of that part names it: `'feature' => 'transport_gps'`.
- Scheduled work for every school: `$this->everySchool('transport:reminders', 'purpose', fn (TenantContext $c) => …, fn ($event) => $event->dailyAt('07:00')->timezone('Asia/Kolkata'))`. Listeners: `$this->listen(Event::class, Listener::class)`. A contract for other modules: `$this->contract(DuesCheck::class, Answer::class, whenOff: NoDues::class)`. A module class never uses `Route`, `Event`, `Schedule`, `Artisan` or `SchoolFanOut` itself (architecture test); its jobs are dropped by the bus where it is off.
- Unfinished work that must stop a switch-off (money, a waiting person): `$this->switchOffCheck(MyCheck::class)`, a `SwitchOffCheck` returning `SwitchOffFinding`s as blocks or warnings. Approvals still waiting are checked for every module already.
- Another module is used only if `module.php` names it, and only through its `Contracts` and `Events`. A core module is never named (it is always on): any module may use its `Contracts` and `Events` and read its `Models` and their `Enums`.
- Never ask in a module's own code whether the module is on. Permissions and routes are closed by the platform; to ask about another module or a part, use `app(Modules::class)->enabled('key')`.
- Everything optional starts off. Switch only through `Modules::switchOn()` / `switchOff($key, $reason)`; never write `school_feature_periods` yourself.
- In tests, `$this->useProbeModules()` adds the test-only modules `probe` and `probe_extra`, and `$this->switchModule($school, 'probe')` switches one. A test that defines engine entries must remove them afterwards (see `tests/Feature/Modules/ModuleEnginesTest.php`).

## Plans in practice

- A feature a plan can switch on or limit is declared beside the code that checks it: `app/Modules/<Module>/plan_features.php` (`'key' => ['kind' => 'flag'|'limit', 'default' => …]`), with a label under `plans.features.<key>` in `en.js`, `ta.js` and `hi.js`. `php artisan access:sync` adds it to every plan with its default (decision 73).
- Check it in the tenant context with `app(Entitlements::class)->allows('key')` or `->limit('key')` (null: no limit). Refuse or skip with a reason; never hide it only in the screen. Plan flags reach the screen in `me.features`, so `session.feature('key')` works for them too.
- Plans, prices and limits are data edited in the console, never constants. Subscriptions and overrides are written only by `app/Platform/Console/Subscriptions`; the application role can only read them.
- In tests, `$this->makePlan('code', ['key' => ['enabled' => true]])` and `$this->subscribe($organization, $plan)`; an organization with no subscription is not limited.

## Permissions in practice

- A module declares its permissions in `app/Modules/<Module>/permissions.php` (name `module.resource.action`, levels, sensitive) with labels in `lang/en/permissions.php`, then adds them to `app/Platform/Access/role_templates.php` from `docs/architecture/08`. Run `php artisan access:sync`.
- Routes check permissions with `->can(...)` or `can:module.resource.action`; record rules go in a policy extending `App\Platform\Access\Policies\Policy`.
- Never check member types or role names in code; check permissions.
- A change that must ask for the password again (bank details, own sign-in settings) calls `PasswordConfirmation::confirm()`; wrong answers count towards the sign-in lockout.
- The screen reads `me.permissions`: `v-can="'x.y.z'"` on elements, `meta: { permission }` on routes.

## Keeping documents current

- Tick boxes in `docs/PLAN.md` when exit criteria are met.
- Update `docs/PROGRESS.md` at the end of every working session.
- Record decisions in `docs/DECISIONS.md` with the reason.
