# 11 – Platform Engines

Phase 0 deliverable 11. The shared services every module uses (SPEC Section 6). Tables are in document 04, Section 4.

Updated 05/12/2026 to match what Phase 1b M1, M2 and M3 part B built (decisions 55 to 71, 73).

Each engine lives in its own folder under `app/Platform/<Engine>/` (one Laravel project at the repository root, decision 30) and is used through a small class. A module declares what it needs from an engine in its own service provider (`Approvals::define`, `CustomFields::entity`, `MessageTemplates::define`, `DocumentTypes::define`, `FileCategories::define`, `Sequences::define`), and calls the engine from its Actions. Engines own their tables; no module writes them.

| Engine | Section | Status |
|---|---|---|
| Approval workflow | 1 | Built, Phase 1b M1 (decision 63). `approvals` flag off until the first workflow |
| Custom fields | 2 | Built, Phase 1b M1 (decision 64). `custom_fields` flag off until the first entity |
| Document templates | 3 | Built, Phase 1b M2 (decisions 69 to 71). `documents` flag off until the first type |
| Charge posting | 4 | Design. Built with fees (Phase 3) |
| Accounting posting | 5 | Design. Built with accounting 4a |
| Import and export | 6 | Design. Built in Phase 1b M4 |
| Messaging, push and live updates | 7 | Built, Phase 1b M2 (decisions 65 to 68) |
| Number sequences | 8 | Built, Phase 1b M1 (decisions 55, 56) |
| Files | 9 | Built, Phase 1b M1 (decisions 58 to 60) |
| Audit log | 10 | Built, Phase 1b M1 (decision 57) |
| Parent service requests | 11 | Design |
| Batch runs | 12 | Design |
| Plans and features | 13 | Built, Phase 1b M3 part B (decision 73) |

Two switches decide whether a feature is on (Section 13): `config/features.php` says whether it is built yet (decision 52), and the organization's plan says whether it is included (decision 73).

For each engine: what it is for, how a module uses it, and the rules it enforces.

---

## 1. Approval workflow engine

**For:** any action that needs a second person: refunds, concessions, receipt cancellation, vouchers, attendance edits, TC, record corrections, leave, purchases, payroll.

**How a module uses it**

The module declares the workflow once, in its provider. Steps name role templates (document 08); each school starts with these steps and can change them under `approvals.workflow.edit`.

```php
Approvals::define(new WorkflowDefinition(
    key:       'fees.refund',
    label:     'fees.refund_workflow',          // translation key
    handler:   RefundApprovalHandler::class,    // implements ApprovalHandler
    steps:     [
        new StepDefinition('accountant'),
        new StepDefinition('principal', minAmount: '10000.00', escalateAfterHours: 48, escalateTo: 'correspondent'),
    ],
    minAmount: '500.00',                        // below this, approved at once
));
```

Then it asks for approval, inside the school's context with the user set:

```php
$request = app(Approvals::class)->request(
    'fees.refund',
    $refund,                                     // the record waiting for a decision
    'Refund ₹4,650 to Kavya Murugan',            // title shown in the inbox
    ['amount' => '4650.00', 'mode' => 'neft'],   // what will happen, as the approver sees it
    '4650.00',                                   // amount as a decimal string
);
```

The module's record stays in a "pending approval" state. The handler named in the definition does the real work: `approved()` when the last step approves (or when no step applies), `rejected()` on rejection, cancellation by the requester, or an out-of-date record. Both run inside the transaction that records the decision; if the handler throws, the decision is not recorded. The handler is named in the definition, not passed with each request, so a queued or escalated request always knows it (decision 63).

**Rules**
- One workflow per key per school (`approval_workflows`, `approval_steps`). Steps apply by amount: the workflow's `minAmount` and each step's own `minAmount`. Other conditions (class, fee head) are not built; the `conditions` column is reserved (decision 63). If no step applies the request is approved at once, recorded with an `auto_approved` action, and the handler runs.
- A request keeps a copy of its steps (`approval_requests.steps`), so a workflow edited later does not change requests already waiting (decision 63).
- The requester can never approve their own request.
- If nobody but the requester holds a step's role, the request goes to the Principal (`Approvals::FALLBACK_ROLE`); the move is recorded and audited, and the people who hold `approvals.workflow.edit` get the `approvals.no_approver` message.
- An approver can name a stand-in for a range of calendar days (IST) in `approval_delegations`. A stand-in's decision is recorded with `on_behalf_of`.
- A step not acted on within its `escalateAfterHours` is handed to its `escalateTo` role by the hourly `approvals:escalate` command. Daily reminders for waiting steps are not built yet.
- The subject's key fields are kept as `subject_fingerprint` when the request is made. A model may say which fields matter by implementing `ApprovalSubject::approvalFingerprint()`; otherwise every column except the timestamps counts. If they differ when the last approver decides, the request closes as `expired` ("this request is out of date") and must be raised again.
- One "My Approvals" inbox across all modules (`GET /api/v1/approvals`), with approve, reject and cancel. Deciding needs no permission of its own; the step names who decides. Approvers get `approvals.waiting` and the requester gets `approvals.approved`, `approvals.rejected` or `approvals.expired` through the messaging pipeline.
- Every decision is an immutable `approval_actions` row and an audit entry.
- The `approvals` flag stays off, and there is no browser journey, until the first module defines a workflow (fee concessions, Phase 3).

---

## 2. Custom fields

**For:** the extra fields every school wants on students, staff, guardians, enquiries, and applications.

**How a module uses it**

The model implements `HasCustomFieldValues` (`customFieldEntity()`), uses the `HasCustomFields` trait, and its table has a nullable jsonb `custom_fields` column. The module registers the entity in its provider:

```php
CustomFields::entity(new CustomFieldEntity(
    key:                 'student',
    model:               Student::class,
    label:               'students.title',
    viewPermission:      'students.student.view',
    editPermission:      'students.student.edit',
    sensitivePermission: 'students.student.view_sensitive',
));
```

The controller fills values with `$student->fillCustomFields($request->input('custom_fields', []))`, never by assigning the column, so sensitive and archived fields the form did not show are kept. Output uses `$student->customFieldValues()`. The Vue form uses `<CustomFieldInputs>` with the definitions from `GET /api/v1/custom-fields/{entity}`, so it renders them without module code.

**How it works**
- A school admin defines a field: label (and label in the regional language), type, options, required or not, whether it shows in lists, whether it is sensitive. Definitions are per school in `custom_field_definitions` (decision 64).
- Values are stored in the entity's `custom_fields` jsonb column, keyed by the field's key (decision 19).
- The trait validates values against the definitions on save.

**Rules**
- Types: text, long text, number, date, choice, multiple choice, yes/no, file. Numbers are kept as decimal strings, never floats (decision 64).
- A field's key and type, and its existing choices, cannot change once any record holds a value for it; labels and new choices can. Removing a field archives it (`archived_at`) and keeps the data; there is no delete.
- A required field is enforced when a record is created and stops a value being cleared, but does not block saving older records that never had it.
- File values are files uploaded in the entity's own file category (`custom_fields.{entity}`, upload needs the entity's edit permission) and are attached to the record on save.
- Sensitive values are left out for people without the entity's sensitive permission, and are written to the audit log as `[hidden]` when the model lists `custom_fields` in `auditedFields()`.
- Definitions are managed under `custom_fields.field.manage` (Principal, School Admin); `custom_fields.field.view` reads them (Vice Principal).
- Custom fields will appear in list columns, filters, import templates, exports, and document merge fields. Each of those engines adds this when it is built; this engine gives them the definitions and a type-aware filter scope (`whereCustomField`).
- A limit of 50 active custom fields per entity per school keeps forms usable (`CustomFields::LIMIT`).
- Guardians are organization-wide records; how their school-defined fields are stored is settled with guardians in Phase 2.
- The settings screen is behind the `custom_fields` flag, off until the first module registers an entity.

---

## 3. Document template engine

**For:** every printed or downloadable document: receipts, TCs, certificates, ID cards, report cards, hall tickets, payslips, letters.

**How a module uses it**

The module declares the document type in its provider, with its data contract (each field with a sample value) and default templates `{en,ta,hi}.html` (and an optional `style.css`) in `resources/documents/<key>/`:

```php
DocumentTypes::define(new DocumentType(
    key:               'fees.receipt',
    label:             'fees.receipt_document',
    fields:            [
        new DataField('student.name', 'Student name', 'Kavya Murugan'),
        new DataField('amount', 'Amount', '4650.00'),
        // ...
    ],
    templateDirectory: resource_path('documents/fees.receipt'),
    viewPermission:    'fees.receipt.view',
    issuePermission:   'fees.receipt.issue',
    keepFile:          true,
    paper:             new Paper('A5', 'landscape'),
));
```

Then it issues a document inside the school's context, with the user set, taking the number in the same transaction:

```php
DB::transaction(function () use ($receipt) {
    $number = app(Sequences::class)->next('fees.receipt', entity: $receipt->legal_entity_id);
    $document = app(Documents::class)->generate('fees.receipt', $receipt, $data, $number, $holderName, 'ta');
});
```

`school` and `document` (number, date, verification URL) are built into every template; modules do not declare them. `school` holds the profile (name, name in the local language, board as printed, affiliation and UDISE codes, address, city, state, PIN code, phone, email) and the file IDs of the logo, letterhead, signature and stamp, for the `image` filter: `{{ school.logo|image }}` (decision 78).

**How it works**
- A template is HTML and CSS with merge fields (`{{ student.name }}`, `{{ amount|inr }}`, `{{ amount|words }}`) and simple loops and conditions. It runs in Twig's sandbox, never PHP or Blade, because schools edit it (decisions 25, 69): only the tags `if`, `for` and `set`; only listed filters; no functions; no method or property access (templates see plain arrays); autoescaping on; an unknown variable is an error. A template over 200 KB is refused.
- The editor shows the type's data contract and a live preview drawn with the sample values (`POST /api/v1/document-templates/{key}/{language}/preview`).
- Rendering sends the HTML to Gotenberg 8, which returns the PDF. Gotenberg runs with JavaScript off and Chromium allowed to load nothing from the network, so a template cannot reach other services; images (the school logo, files by ID) are put into the page as data (decision 71).
- Default templates ship with each module. Without a school row the school uses the default (version 0); a school edits its own copy.

**Rules**
- Templates are versioned in `document_templates`. Saving publishes a new version; the earlier one stays unchanged for the documents that used it. A school can go back to the default.
- Every issued document is a `generated_documents` row with its type, template version, data snapshot, number, holder's name and a 16-character verification code. Only its status fields can change; rows are never deleted. The module never writes this table or the PDF itself.
- `{{ document.verification_url|qr }}` draws a QR code (SVG, decision 70) that opens `/verify/{code}` on the school's own address. The page shows only whether the document is genuine or cancelled, its type, number, date and holder's name.
- Types marked `keepFile` (receipts, TCs, report cards after publish, payslips) store their PDF as a file in the `documents.issued` category. Others are drawn again from the same template version and snapshot when opened.
- The PDF is served through `GET /api/v1/documents/{id}/pdf` after the type's view permission.
- A wrong document is cancelled with a reason (`Documents::cancel`); the verification page then says so. Nothing is deleted or changed.
- Filters provided: `inr` and `number_in` (Indian number format), `words` (rupees in words), `date` (DD/MM/YYYY), `mask_aadhaar`, `qr`, `image` (a file by ID). Aadhaar is printed only through `mask_aadhaar`. Amounts in words are in English and Hindi; Tamil waits for a native speaker to check the rules (decision 71). Barcodes wait for the first document that needs one (decision 70).
- Templates are managed under `documents.template.edit`; `documents.template.view` reads them.
- Bulk generation (a merged PDF or a ZIP, as a batch with progress) waits for the first type issued in bulk, ID cards in Phase 2 (decision 71).
- The settings screen is behind the `documents` flag, off until the first module defines a type.

---

## 4. Charge posting API

**For:** letting any module charge a student without knowing how fees work.

```php
$demand = app(ChargePoster::class)->post(new Charge(
    student:    $student,
    feeHead:    $libraryFineHead,
    amount:     '350.00',
    dueOn:      today()->addDays(7),
    source:     $libraryTransaction,     // what caused it
    narration:  'Late return: "Wings of Fire", 7 days',
));

app(ChargePoster::class)->cancel($demand, reason: 'Book found in library');
```

**Rules**
- A charge becomes a `fee_demands` row with `source = charge`, and posts to the books through the accounting posting service.
- The same source record cannot be charged twice (unique on source and fee head).
- A charge can be cancelled by its owning module only while it is unpaid. Once paid, the module must request a refund.
- The fee head decides the legal entity, bank account, income account, and GST.
- Other modules never read or write fee tables. To ask "does this student have dues?" they use the `DuesCheck` contract.

---

## 5. Accounting posting service

**For:** turning business events into balanced journal entries. Designed in detail in document 10.

```php
// In Fees: nothing about accounts.
event(new PaymentReceived($payment));

// In Accounting: a listener that runs in the same transaction.
Posting::for($payment->legalEntity)
    ->event('fee.payment_received', source: $payment)
    ->lines(PaymentReceivedRule::build($payment))
    ->post();
```

**Rules**
- One posting rule class per event and per accounting basis, each with unit tests built from the worked examples.
- Listeners run synchronously inside the caller's transaction for money events, so a receipt without its journal entry cannot exist.
- Idempotent by (entity, source, event key).
- Refuses to post if the entity has no accounting basis, the period is locked, a mapped account is missing or inactive, or the lines do not balance. The business action then fails with a clear message.
- `Posting::reverse($entry, reason)` creates the mirror entry and links the two.

---

## 6. Import and export framework

**For:** moving a school's data in from Excel, and getting any list out.

**Import steps**

```mermaid
flowchart LR
    A[Download template<br/>with the school's custom fields] --> B[Upload file]
    B --> C[Map columns<br/>remembered per school]
    C --> D[Dry run<br/>validate every row]
    D --> E[Preview: OK, warnings, errors<br/>download error file]
    E --> F{Proceed?}
    F -- fix and re-upload --> B
    F -- yes --> G[Live run on the queue<br/>with progress]
    G --> H[Summary and audit entry]
    H --> I[Rollback available<br/>until records are used]
```

**How a module adds an importer:** it writes one class that declares the columns (name, type, required, example, validation rules, lookups) and a `persist(row)` method. The framework does the template, mapping, validation, preview, queueing, error file, and rollback. Uploaded files go through the files engine (Section 9).

**Rules**
- A dry run writes nothing. The live run processes rows in chunks; one bad row never stops the others.
- Lookups are forgiving and reported: "VI", "6", and "Class 6" all match Class 6; dates accept DD/MM/YYYY, DD-MM-YY, and Excel serial dates; mobile numbers are cleaned to ten digits.
- Possible duplicates (same name and date of birth, or same admission number) are shown as warnings for the user to decide.
- Every row records the record it created, so a whole batch can be rolled back. Rollback is refused for records that have since been used (for example a student with a payment).
- Imports of money (opening fee balances, opening account balances) show control totals for the user to confirm before the live run.
- Historical importers (old receipts, old TC numbers, past marks) move the number sequences forward so new numbers continue from the school's last one (Section 8).

**Export rules**
- Any DataTable can export what is currently filtered, to Excel or PDF, respecting the user's column choices and permissions.
- More than 1,000 rows runs on the queue and delivers a download link.
- Exports containing personal data need `data.export.personal`, are logged with the filter and row count, and the file link expires in 24 hours.

---

## 7. Messaging pipeline

**For:** every message to a parent, student, or staff member, on every channel.

**How a module uses it**

The module declares each message in its provider. The category and the channels it may use belong to the template, not to each send (decision 65):

```php
MessageTemplates::define(new TemplateDefinition(
    'attendance.absent',
    MessageCategory::Transactional,
    ['name', 'date'],                                  // variables, used as {{ name }}
    [Channel::InApp, Channel::WhatsApp, Channel::Sms],
));
```

Default wording is in `lang/{en,ta,hi}/message_templates.php` under the key, per channel. Then it sends to people, never to phone numbers:

```php
app(Messaging::class)
    ->toUsers($userIds)            // or toMembers($membershipIds), or to($recipients)
    ->about($student)
    ->template('attendance.absent', ['name' => $student->name, 'date' => $date])
    ->priority(Priority::High)     // optional; Normal by default
    ->send();
```

`to()` takes a module's own `MessageRecipient`. Recipient types are found through a registry (`Recipients::register`): `member` (a staff membership, read through `UserDirectory`) exists now; `guardian` arrives in Phase 2. A module never calls a channel driver or `Mail` directly.

**What the pipeline does for each recipient**

Each recipient's message runs as its own queued job (`DeliverMessage`).

```mermaid
flowchart TB
    A[Recipient + template] --> X{Same template, person and record<br/>in the last 10 minutes?}
    X -- yes --> Z[Skipped, recorded]
    X -- no --> C[Pick language<br/>the person's, else English]
    C --> I1[In-app, free, always]
    I1 --> D{Quiet hours and priority Normal?}
    D -- yes --> W[Held until quiet hours end]
    D -- no --> P[Push, free, unless switched off]
    W --> P
    P --> E[Next channel in the category's order]
    E --> B{Switched off by the person,<br/>or no approved school template?}
    B -- yes --> Z2[Channel skipped, recorded]
    Z2 --> E
    B -- no --> F{Wallet has credit?}
    F -- no --> G[Channel skipped; wallet holders<br/>told once a day]
    G --> E
    F -- yes --> H[Send through the channel driver]
    H --> R{Delivered?}
    R -- yes --> J[Record delivery and cost]
    R -- failed or no receipt in time --> E
    R -- number invalid --> L[Flag the address]
```

**Rules**
- Channels: in-app, push, email, WhatsApp, SMS, voice call. In-app and push are always sent and are free. After them, the pipeline tries the first channel in the category's order that the person can receive, and stops at the first confirmed delivery. Until school settings exist (M4) the order per category comes from `config/messaging.php` (decision 65).
- A school's own wording, DLT template ID, WhatsApp template name and approval status per channel and language are rows in `message_templates`. A paid channel (SMS, WhatsApp, voice) is used only with an approved school row; without one, or without credit, the channel is skipped and the reason logged.
- Categories: transactional, service, promotional. Transactional messages cannot be switched off. People can switch off service and promotional messages per channel, except in-app (`/api/v1/me/notification-preferences`). Emergencies ignore these choices.
- Quiet hours are the person's own, else 21:00 to 07:00 IST. Normal messages are held until they end, except in-app. High and Emergency priority skip quiet hours and go on the `critical` queue (one-time codes, payment confirmations).
- An emergency goes to every channel in `messaging.emergency_channels` at once.
- Sending is throttled per channel (`RateLimited` job middleware).
- Every attempt is a `messages` row: recipient, channel, status, provider and provider reference, units, cost, and the attempt it falls back from. `messages`, `notifications` (the in-app inbox) and `message_batches` keep the history; the first two are partitioned by month.
- A paid message charges the school's wallet for that channel when the provider accepts it. Wallets (`credit_wallets`) hold rupees per school and paid channel, with an append-only ledger (`credit_transactions`). Prices come from `config/messaging.php` (decision 65); WhatsApp and voice are used only when the school's plan includes them (decision 73), otherwise skipped with the reason `not_in_plan`. Top-ups are the `messaging:topup` command until the Super Admin console has them.
- A failed message, or one with no delivery receipt within the channel's wait, falls to the next channel; `messaging:check-receipts` runs every minute. Provider webhooks will call `DeliveryReceipts::record()`; their endpoints arrive with the first real provider.
- SMS, WhatsApp and voice have only the `fake` driver, which records messages and simulates receipts; it is refused in production (decision 6, 65). Email goes through Laravel mail (Mailpit locally).
- The same template to the same person about the same record is not sent twice within 10 minutes (`messaging.dedupe_minutes`).
- Sign-in messages (one-time codes, password reset, lockout notice) use the same channel drivers but not the school pipeline, and are not charged to a school's wallet; the platform pays for them (decision 66).
- Screens: the message log (`messaging.log.view`), wallets (`messaging.wallet.view`) and the school's template wording (`messaging.template.view` / `.edit`).

### Push notifications

- Push goes to Firebase Cloud Messaging's HTTP v1 API directly, from `FcmDriver`: the service account's key signs a short JWT with PHP's `openssl`, exchanged for an access token cached for 55 minutes. No Firebase library (decision 67).
- Push goes with every in-app message, in the in-app wording, but waits out quiet hours with the paid channels.
- A person is reached on every signed-in device that has a push token. Tokens live in `user_devices.push_token` and are set and cleared only through `DeviceRegistry` (decision 37). The device sends its token with `PUT /api/v1/auth/devices/current/push-token`. A token FCM reports as unregistered is cleared.
- The payload is the in-app subject and body, with the record's IDs as data; the app fetches the record itself through the API.
- The `fake` push driver stays the default until a Firebase project exists.

### Live updates

- Live updates use Laravel Reverb, with `laravel-echo` and `pusher-js` in the browser (decision 68).
- Channels are private and named by tenant: `school.{school}.user.{user}`, with public IDs. `PersonalChannel` authorises a channel only when the school and the user in its name are the request's own tenant context and signed-in person (`POST /api/v1/broadcasting/auth`, behind `tenant`, `auth:sanctum` and `member`). A new kind of channel needs the same check.
- Only IDs are broadcast; screens fetch the record through the API.
- The first use is the bell: a new in-app message is broadcast at once (`NotificationCreated`). The bell still polls, every minute without a socket and every five minutes with one.
- The browser client is loaded only when the server reports a Reverb key, after the first screen, so it stays out of the initial bundle. Broadcasting is `log` in tests and wherever no Reverb is running.

---

## 8. Number sequences

**For:** admission numbers, receipt numbers, TC numbers, voucher numbers, employee codes.

**How a module uses it**

The module declares the series and the format a school starts with, in its provider:

```php
Sequences::define(new SeriesDefinition(
    key:       'fees.receipt',
    label:     'fees.receipt_series',
    format:    new SequenceFormat(prefix: 'SMS/{period}/', padding: 6),
    resetRule: ResetRule::PerPeriod,
));
```

Then it takes a number inside the transaction that stores it:

```php
$no = app(Sequences::class)->next('fees.receipt', entity: $legalEntityId, period: '27-28');
// "SMS/27-28/000124"
```

**Rules**
- All series are in the one `number_sequences` table. The row with an empty `period_key` is the series: it holds the format (prefix, suffix, padding, reset rule), and is also the counter when the series never resets. A series that resets yearly (calendar year in IST) or per named period keeps one counter row per period (decision 55). The prefix and suffix may contain `{period}` and `{year}`.
- A number is taken with a row lock on the series row inside the caller's transaction, so two users can never get the same number, and a rolled-back transaction does not consume one. `next()` refuses to run outside a transaction. This keeps receipt and TC series free of gaps.
- Reset rules: never, yearly, per period (`ResetRule`).
- Changing the format affects only future numbers. The next value can be moved forward, never backward; a database trigger refuses a counter that moves backward, and nobody may delete a counter.
- `legal_entity_id` has no foreign key until `legal_entities` exists (Phase 1b M4).
- Uniqueness is also enforced by a unique index on the owning table.
- The API is `/api/v1/number-series` (`sequences.series.view` / `.edit`). There is no screen until the first module declares a series, or the setup wizard, whichever comes first (decision 56).

---

## 9. Files

**For:** every uploaded or generated file.

**How a module uses it**

The module declares each kind of file it accepts, in its provider:

```php
FileCategories::define(new FileCategory(
    key:              'students.photo',
    types:            ['image/jpeg' => ['jpg', 'jpeg'], 'image/png' => ['png']],
    maxBytes:         2 * 1024 * 1024,
    uploadPermission: 'students.student.edit',
    thumbnails:       true,
));
```

The browser asks for an upload (`POST /api/v1/files`) and gets a signed URL, PUTs the bytes straight to the bucket, then confirms (`POST /api/v1/files/{id}/confirm`). The module's Action then links the file to its record with `FileStorage::attach($file, $record)`; the record's `view` policy decides who may download it. Server-made files (issued documents) use `FileStorage::storeGenerated()` in a category marked `serverOnly`.

**Rules**
- Only `App\Platform\Files\FileStorage` reaches the bucket (architecture test). Paths are built there from the tenant context (`org/{org}/school/{school}/{category}/{yyyy}/{mm}/{id}`); no caller can choose one. The database holds the metadata in `files` (model `StoredFile`, decision 60); no file is ever publicly addressable.
- Storage is SeaweedFS through its S3 API locally and in tests (bucket `vidyamesh-test` for tests); production can use DigitalOcean Spaces or AWS S3 unchanged, because the code speaks only S3 (decision 58).
- Upload checks: allowed content types and extensions per category, a size limit per category, and who may upload. On confirm the server reads the object back: real size, content type from the bytes (`finfo`), the name's extension, and a SHA-256. A file that breaks its category's rules is removed with its row (decision 60).
- Uploads never confirmed are removed after a day (`files:prune`, daily at 02:00).
- Each file is scanned by a queued job (`ScanFile`) through the `VirusScanner` contract and marked pending, clean, or infected. Servers use ClamAV (`clamd`, INSTREAM over TCP); the `skip` driver is allowed only in `local` and `testing` (decision 59). If the scanner is unavailable the file stays pending. Until it is clean it can be opened only by its uploader. Infected files are removed from the bucket; the row stays as the record.
- Downloads are signed URLs valid for five minutes, issued only after the policy check on the owning record.
- Images in a category with thumbnails get a WebP thumbnail, 320 px on the long side, re-encoded so camera data such as GPS position is dropped. Pictures over 40 megapixels are not decoded (decision 60).
- Files are uploaded in a school. Organization-level files come with organization settings. The one exception is a sign-up's documents, before any organization exists: `FileStorage` signs, checks, scans and serves them under `platform/signups/{id}/` with the same rules, and the console keeps their rows in `signup_documents` (decision 74).
- Storage used is counted per school (`FileStorage::usedBytes()`). The plan's `storage_gb` limit covers the whole organization and is checked when an upload starts; files the server makes (issued documents) are never refused (decision 73).
- Browser uploads need the bucket's CORS rules to list every school address; custom school domains are added when they are verified (decision 60).

---

## 10. Audit log

**For:** answering "who did what, when, and what did it look like before".

**How a module uses it**

A model uses the `Auditable` trait and lists the fields to track, and which are sensitive, in `auditedFields()`. Anything else is written with `AuditLogger::record($event, $subject, old:, new:, label:)`; an action that needs a reason wraps its work in `AuditLogger::because($reason, fn () => ...)`.

**Rules**
- One `audit_logs` table, partitioned by month, append-only for both the application and platform roles (decision 57). Entries cannot be changed or deleted.
- Each entry records the user, the impersonator if any, the event, the record, old and new values of changed fields, a reason where the action required one, the IP address, and the request ID.
- Entries carry the scope they were written in: a school, an organization, or the platform (no organization). A school sees its own entries; the organization sees its own and every school's; the platform log is seen only in platform scope.
- Sensitive fields (Aadhaar, medical, bank details, sensitive custom fields) are written as `[hidden]`; the entry shows that the field changed.
- Financial, academic, permission, and personal-data models are always tracked.
- Sign-ins and failures stay in `login_events` (global identity data, decision 37) and are not copied into the audit log.
- Recorded today: role and permission changes, approval requests, decisions, escalations and delegations, workflow edits, infected files, and the Super Admin console's organization, school and domain changes, and the start and end of each support session (in the platform log and the school's own; every entry made during one names the staff member as impersonator). Exports, views of sensitive data and settings changes are recorded when those features are built.
- School admins search their own school's log by user, record, event and date (`GET /api/v1/audit-logs`, `audit.log.view`). A record's detail page shows its own history.

---

## 11. Parent service requests

**For:** letting a parent ask for something without visiting the office: a bonafide certificate, a duplicate ID card, a bus route change, a name or date-of-birth correction.

**How it works**
1. The school defines request types: a form, an optional fee, and an approval workflow.
2. The parent submits from the app. If there is a fee, a charge is posted and must be paid first.
3. The request follows its approval workflow.
4. On approval the linked action runs (issue the certificate, apply the correction, change the allocation) and the parent is notified with the document attached.

**Rules**
- Built entirely from the other engines: custom-field-style forms, charge posting, approvals, documents, messaging.
- Status is visible to the parent at every step.
- Requests that change records (corrections) require an evidence upload.

---

## 12. Batch runs

**For:** showing progress and results of any long task (bulk PDFs, imports, exports, bulk messages, promotion, payroll).

**Rules**
- One row per run with totals for done and failed, updated as jobs finish.
- The screen shows a progress bar through the real-time channel or polling, and lists the items that failed with the reason.
- Failed items can be retried without redoing the rest.
- A run can be cancelled; items already done stay done and are listed.

---

## 13. Plans and features

**For:** what an organization's plan includes (flags) and how far it may grow (limits), and the subscription that says which plan applies (decision 73). Plans, prices and limits are data the Super Admin console edits; the features themselves are code.

**How a module uses it**

The module declares each feature it checks in a `plan_features.php` file beside its `permissions.php`, with a label under `plans.features.<key>` in each language file. `access:sync` copies the catalogue into `features` and gives every plan a row with the default.

```php
// app/Modules/Transport/plan_features.php
return [
    'transport' => ['kind' => 'flag', 'default' => false],
    'vehicles' => ['kind' => 'limit', 'default' => 5],   // null: no limit
];
```

Inside the tenant context it asks `Entitlements`, resolved once per piece of work:

```php
$plan = app(Entitlements::class);
if (! $plan->allows('transport')) { /* refuse or skip, with a reason */ }
$limit = $plan->limit('vehicles');   // null when there is none
```

**Rules**
- A flag is the plan's value, replaced by an organization override, replaced by a school override. A limit applies to the whole organization and takes only an organization override. Overrides carry a reason and are set in the console.
- An organization with no subscription at all is not limited (only code makes one; the console creates every organization with a trial). Once a subscription has ended, the last plan still applies.
- `GET /me` lists every plan flag in `features`, and a feature that is also a build switch in `config/features.php` is on only when both allow it, so the screen's `session.feature()` needs no change.
- Using more than a lowered limit is not undone; only further growth is refused.
- Built checks: schools (console, adding a school), `storage_gb` (upload start), `custom_domains` (adding a domain), `whatsapp` and `voice` (messaging pipeline).
- Subscriptions and overrides can be read by the application role but changed only by the console (`TenantSchema::readOnlyForApplication`). The daily `subscriptions:advance` moves trials and paid periods to grace and then to expired (document 03, Section 11).
- The console's home page shows the platform's figures (decision 77): small platform tables are read live, and message counts come from `platform_usage_days`, filled nightly by `usage:summarise`.
