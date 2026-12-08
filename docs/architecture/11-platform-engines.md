# 11 – Platform Engines

Phase 0 deliverable 11. The shared services every module uses (SPEC Section 6). Tables are in document 04, Section 4.

Updated 06/12/2026 to match what Phase 1b M1, M2, M3 part B, M4 part F and M5 built (decisions 55 to 71, 73, 80, 84).

Each engine lives in its own folder under `app/Platform/<Engine>/` (one Laravel project at the repository root, decision 30) and is used through a small class. A module declares what it needs from an engine in its own service provider, inside `declarations()` (`Approvals::define`, `CustomFields::entity`, `MessageTemplates::define`, `DocumentTypes::define`, `FileCategories::define`, `Sequences::define`, `GoLiveChecks::define`, `Importers::define`), and calls the engine from its Actions. What is declared there belongs to the module and is held back where the module is off (Section 14). Engines own their tables; no module writes them.

| Engine | Section | Status |
|---|---|---|
| Approval workflow | 1 | Built, Phase 1b M1 (decision 63). `approvals` flag on since the first workflow, student corrections (decision 98) |
| Custom fields | 2 | Built, Phase 1b M1 (decision 64). `custom_fields` flag on since students, the first entity (decision 90) |
| Document templates | 3 | Built, Phase 1b M2 (decisions 69 to 71). `documents` flag on since the transfer certificate (decision 107) |
| Charge posting | 4 | Built, Phase 4a M3 part B (decision 117): the Fees contract `Charges` |
| Accounting posting | 5 | Built: the journal, Phase 4a M1 part A (decision 110); the posting rules, part B (decision 115) |
| Import and export | 6 | Built, Phase 1b M4 part F (decision 84). Engine and API only: the first importers and the import screens come in Phase 2 |
| Messaging, push and live updates | 7 | Built, Phase 1b M2 (decisions 65 to 68) |
| Number sequences | 8 | Built, Phase 1b M1 (decisions 55, 56) |
| Files | 9 | Built, Phase 1b M1 (decisions 58 to 60) |
| Audit log | 10 | Built, Phase 1b M1 (decision 57) |
| Parent service requests | 11 | Design |
| Batch runs | 12 | Design |
| Plans and features | 13 | Built, Phase 1b M3 part B (decision 73) |
| Search | 15 | Built, Phase 2 M2 part E3 (decision 99): students and guardians |
| Module switches | 14 | Built, Phase 1b M5 (decision 80). **Settings → Modules** is on since the first part a school switches, the full Aadhaar number (decision 96) |

Two switches decide whether a feature is on (Section 13): `config/features.php` says whether it is built yet (decision 52), and the organization's plan says whether it is included (decision 73). Section 14 adds a third, the school's own choice, and one place that enforces all three for a whole module (decision 80, Phase 1b M5).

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
- The `approvals` flag is on since the first workflow, corrections to a student's name, date of birth and category (decision 98), with its browser journey (`tests/e2e/student-corrections.spec.js`). A request's `payload` is kept as a list of key and value pairs, so the approver reads it in the module's order (decision 98). Settings → Approval workflows has its API but no screen yet.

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
- The settings screen is behind the `custom_fields` flag, on since students registered the first entity (decision 90).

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
- A wrong document is cancelled with a reason (`Documents::cancel`); the verification page then says so. Nothing is deleted or changed. A type marked `cancelledByModule` (the TC, whose cancellation the Principal approves) is cancelled only through its module, never from `POST /api/v1/documents/{id}/cancel` (decision 107).
- Filters provided: `inr` and `number_in` (Indian number format), `words` (rupees in words), `date` (DD/MM/YYYY), `mask_aadhaar`, `qr`, `image` (a file by ID). Aadhaar is printed only through `mask_aadhaar`. Amounts in words are in English and Hindi; Tamil waits for a native speaker to check the rules (decision 71). A module that prints a date in words (a date of birth on a TC) uses `DateInWords::say()`, in English and Hindi too (decision 107). Barcodes wait for the first document that needs one (decision 70).
- A type marked `printout` (a register, decision 109) is drawn with `Documents::print($key, $data, $language, $rows, $filter)` from the school's template: it has only `document.date` (the day printed), no number, code, `generated_documents` row or kept file, and `generate()` refuses it. A module counts its lines first with `Documents::assertPrintable($rows)`: at most `documents.printout_max_rows` (2,000). Each printing is audited as `document.printed`.
- Templates are managed under `documents.template.edit`; `documents.template.view` reads them.
- Bulk generation (a merged PDF or a ZIP, as a batch with progress) waits for the first type issued in bulk, ID cards in Phase 2 (decision 71).
- The settings screen is behind the `documents` flag, on since the first type, the transfer certificate (decision 107).

---

## 4. Charge posting API

**For:** letting any module charge a student without knowing how fees work. Built in Phase 4a M3 part B (decision 117) as the Fees contract `App\Modules\Fees\Contracts\Charges`; a module that names `fees` in its `module.php` `requires` uses it.

```php
// Inside the transaction that records the module's own record:
$due = app(Charges::class)->charge(new Charge(
    student: $student,
    feeHead: $libraryFineHeadUlid,       // a charge or fine head the module was set up with
    amount:  '350.00',
    label:   'Late return: Wings of Fire',
    dueOn:   FeeDay::today()->addDays(7),
    source:  $libraryTransaction,        // what caused it
));                                      // the due's public ID

app(Charges::class)->cancel($libraryTransaction, reason: 'Book found in library');
```

**Rules**
- A charge becomes a `fee_demands` row with `source = charge`, owed in the student's year that holds the day charged (`on`, today when not given), and posts to the books that day through the accounting posting service (nothing on cash basis or before the books start).
- One live due per source record. Charged again with the same head and amount it changes nothing; with another amount it replaces the due while nothing is paid or taken off, and is refused after.
- A charge can be cancelled by its owning module only while it is unpaid. Once paid, the module must request a refund.
- Only charge and fine heads. The fee head decides the legal entity, bank account, income account, and GST.
- Where Fees is off the contract refuses with `ModuleOff` (`ChargesOff`).
- Other modules never read or write fee tables. To ask "does this student have dues?" they use the `DuesCheck` contract.

---

## 5. Accounting posting service

**For:** turning business events into balanced journal entries. Designed in detail in document 10. It lives in the core module **Books** (`app/Modules/Books/Posting`), not in the platform, because it reads School Setup's legal entities (decision 110); it is always on.

```php
// In Fees, inside the transaction that records the payment: what happened, no accounts but the fee head's.
app(Postings::class)->record(new PaymentReceived($entity, $date, $payment, 'Receipt R/27-28/000123', $student,
    PaidInto::cash(), [new Allocation($tuitionHead->account, '12500.00')]));

// In Books, the rule for the event and the entity's basis gives the lines and posts them (decision 115):
// accrual: Dr cash 12,500 / Cr fees_receivable 12,500 (the student); cash: Dr cash / Cr Tuition Fees.
```

**Rules**
- `Journal` is the only writer of `journal_entries` and `journal_lines`. A line names an account by system key (resolved through `account_mappings`) or the account itself; amounts are decimal strings.
- Modules post through the contract `Books\Contracts\Postings` with the events in `Books\Contracts\Posting` (decision 115), never through `Journal` themselves. One rule class per event (`Books\Posting\Rules`) with a method for each accounting basis; the worked examples of document 10 are its tests. A bounced cheque or cancelled receipt is `Postings::reverse()` of its payment.
- The caller posts inside its own transaction, so a receipt without its journal entry cannot exist, and a refusal fails the business action with its message.
- Idempotent by (entity, source, event key): posting again answers the entry already made.
- The entry goes into the open month of the entity's books holding its date, for the campus of the context, by the person in the context, numbered from its year.
- Refuses to post if the entity has no accounting basis, the date has no open month, a mapped account is missing, or the lines do not balance. The business action then fails with a clear message. The database checks the same again (document 04, Section 9).
- `Journal::reverse($entry, $date, $narration)` posts the mirror entry, under the event `….reversed`, and links the two; an entry is reversed once.

---

## 6. Import and export framework

**For:** moving a school's data in from Excel, and getting any list out.

**Import steps**

```mermaid
flowchart LR
    A[Download template<br/>with the school's custom fields] --> B[Upload .xlsx or .csv<br/>through the files engine]
    B --> C[Read once into import_rows<br/>mapping proposed]
    C --> D[Save the mapping<br/>remembered per school]
    D --> E[Dry run on the queue<br/>every row checked, nothing written]
    E --> F[Preview: counts, errors and warnings per row,<br/>control totals, error file]
    F -- fix and upload again --> B
    F -- totals confirmed --> G[Live run on the queue<br/>one transaction per row]
    G --> H[Summary and audit entry]
    H --> I[Rollback of the batch<br/>refused once a record is used]
```

**How a module adds an importer**

It declares the importer in its provider, inside `declarations()`, so the importer belongs to the module and is refused where the module is off (Section 14):

```php
Importers::define(new ImporterDefinition(
    key:        'students',
    label:      'students.import.label',
    class:      StudentImporter::class,
    permission: 'students.student.import',
));
```

The class implements `Importer`. It lists its columns (`ImportColumn`: key, label, type, required, example, extra validation rules, header aliases, and `total: true` on a decimal column that needs a control total). The types are text, integer, decimal, date, mobile, email, yes/no, choice (with the other ways of writing each choice) and lookup. It also says which custom field entity, if any, adds columns, and implements five methods:

- `lookup($column, $text)` finds the record a lookup cell names.
- `check($values, $rowNo, $context)` applies rules across columns and against existing records, returning errors and warnings. `$context->seen()` finds an earlier row of the same file with the same value.
- `persist($values, $context)` saves one row and returns the record it made.
- `inUse($record)` says whether the record has been used since.
- `undo($record)` removes or cancels the record for a rollback. A financial or academic record is cancelled, never hard-deleted (rule 7).

The engine does the rest: template, reading, mapping, checks, preview, queueing, error file and rollback. The engine's own tests use a test-only importer (`tests/Support/NoteImporter.php`) until the first real one.

**API** (behind `imports.batch.run`, and the importer's own permission for everything about its batches)

| Route | What it does |
|---|---|
| `GET /api/v1/imports/importers` | The importers this person may run, with their columns (custom fields included) |
| `GET /api/v1/imports/importers/{key}/template` | The Excel template: the columns, an example row, and a sheet explaining each column |
| `GET /api/v1/imports` | The latest 50 batches |
| `POST /api/v1/imports` | Starts a batch from a confirmed upload in the `imports.source` category |
| `GET /api/v1/imports/{batch}` | The batch with its counts, totals, headers and mapping, and its rows with errors, warnings or failures, 50 at a time |
| `PUT /api/v1/imports/{batch}/mapping` | Saves the mapping and starts the dry run |
| `POST /api/v1/imports/{batch}/run` | Starts the live run (`totals_confirmed` when the batch has control totals) |
| `POST /api/v1/imports/{batch}/rollback` | Rolls the whole batch back |
| `GET /api/v1/imports/{batch}/errors` | The error file |

**Tables:** `import_batches`, `import_rows` and `import_mappings` (document 04). A batch moves through reading → mapping → checking → checked → running → completed, and may then be rolled back. If a step cannot finish, the batch is marked failed with the reason. Batches and rows are never deleted.

**Rules**
- Files are at most 5 MB and 10,000 rows. They are read once; empty rows are skipped; each row keeps its row number in the file.
- The mapping is proposed from the mapping the school last saved for that importer, then from the column labels, keys and aliases. A required column must be mapped, and a column can be mapped only once.
- A dry run writes nothing but the batch's own rows. The live run saves only rows without errors (warnings included), in chunks, each in its own transaction, so one failure never stops the others. A failed row is recorded with its reason.
- Values are forgiving and reported:
  - "VI", "6", "Std VI" and "Class 6" all match Class 6.
  - Dates are read as DD/MM/YYYY, DD-MM-YY, DD.MM.YYYY, YYYY-MM-DD or Excel serial numbers, never month first.
  - Mobile numbers are cleaned to ten digits.
  - Amounts are read as decimal strings, never floats.
  - Yes and no are understood in English, Hindi and Tamil.
- Custom field columns are checked by the custom fields engine (Section 2), as the form checks them.
- Possible duplicates are warnings for the person to decide. Each importer says what a duplicate is, for example the same name and date of birth, or the same admission number.
- Every imported row records the record it made, so the whole batch can be rolled back. Rollback is refused if any of those records has since been used (for example a student with a payment).
- Imports of money (opening fee balances, opening account balances) show a control total for each money column. The person confirms the totals before the live run.
- Historical importers (old receipts, old TC numbers, past marks) move the number sequences forward, so new numbers continue from the school's last one (Section 8). This is each such importer's job, in `persist()`.
- Every live run and rollback is audited with its counts.

**Export rules**
- `Exports::download($what, $columns, $rows, 'xlsx'|'csv', $filter, $personal)` sends a list to the browser as Excel or CSV. Dates are written as DD/MM/YYYY, and numbers that are identifiers stay text.
- A list with personal data needs `data.export.personal`, which is never usable during a support session.
- Every export is audited with what was exported, the filter, the row count and whether it held personal data.
- **Not built yet:**
  - The DataTable's export button arrives with the first list that exports.
  - Exports above 1,000 rows, which are refused today, will run on the queue and deliver a link that expires in 24 hours (with `batch_runs`, Section 12).
  - PDF exports.
  - The school's full data export when it leaves.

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
- The API is `/api/v1/number-series` (`sequences.series.view` / `.edit`). **Settings → Number series** came with the first series, admission numbers (decision 90): it shows each series with its next number and changes the format, the reset rule and, for a series that never resets, the next number. Moving a per-period counter forward has its API but no screen yet; it comes with the first such series (receipts, Phase 4a).
- A module may let a person type a number instead (admission numbers for students admitted before the school used Vidyamesh); the module then skips series numbers already taken (decision 90).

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
- `AuditTrail::fieldChanges($subjectType, $ids, $fields)` reads back the changes to some fields of some records, oldest first, with the reason: the Admission and Withdrawal Register prints them as dated amendments (decision 109).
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

---

## 14. Module switches

**Status: confirmed by the product owner on 05/12/2026 (decision 80); built as Phase 1b M5, parts A to E.**

**Built (part A):** manifests and `ModuleRegistry`; each optional module as a plan flag; `school_feature_periods` and `Modules` (`enabled`, `available`, `switchOn`, `switchOff`); the permission gate in `PermissionResolver` and the role editor; the route gate `module:<key>` through `ModuleServiceProvider::routes()`; module and part keys in `/me`. School Setup is declared as a core module.

**Built (part B):** engine definitions. A module's provider declares everything in `declarations()`, which the base provider runs inside `Ownership::declaring()`, so each document type, message template, workflow, custom field entity (with its file category), file category, number series and go-live check is recorded as the module's. Each registry leaves the module's entries out of its lists and throws `ModuleOff` (answered as 403 `module_off`) when one is used where the module is off. Outside a school nothing is held back. An issued document keeps its type's name on the public check (`DocumentTypes::declared`). A message already queued when its module went off is skipped with the reason `module_off`. A waiting approval of a module that is off leaves every inbox, is not escalated and cannot be decided, and carries on as it was when the module is back.

**Built (part C):** background work. `everySchool($name, $purpose, $work, $when)` makes a scheduled command that visits only the schools using the module; `listen($event, $listener)` skips a listener where the module is off; `contract($contract, $answer, $whenOff)` binds the owner's answer or its answer for when it is off. The job bus has one pipe, `SkipJobsOfModulesOff`, which drops (logs, does not fail or retry) a job, or a queued listener, whose class sits in the folder of a module that is off in the job's school. The architecture test refuses a module class that uses `Route`, `Event`, `Schedule`, `Artisan` or `SchoolFanOut` itself, and a rules test refuses one module using another beyond its manifest (only its `Contracts` and `Events`, or a core module's `Models` and `Enums`).

**Built (part D):** switching off and the API. `Modules::review()` gives what is on and needs the module, the blocks and the warnings; the platform blocks on the module's approvals still waiting, and a module adds its own with `switchOffCheck(Class::class)` (a `SwitchOffCheck` returning `SwitchOffFinding`s). `switchOff` is refused while anything blocks; `switchOnWithRequirements` switches on what is missing, nearest first, in one transaction. API under `/api/v1/school/modules` (`school.module.view`, `school.module.manage`, school addresses only): the list (on, available in the plan, since when, requires, works with, missing, needed by), `GET {key}/review`, `POST {key}/on` (`with_requirements`), `POST {key}/off` (`reason` required). A refusal answers 422 with `code` and the `modules` in the way, which the screen names. The answer of `Modules` is kept per tenant context, so nothing carries over between requests or jobs.

**Built (part E):** **Settings → Modules** (`resources/js/pages/settings/ModulesPage.vue`): each module with its parts, on or off or not in the plan, since when, what it needs and works with; switching on offers what it needs; switching off shows the review, refuses while anything blocks and asks for a reason. It sat behind the `modules` build switch until the first part a school switches, the full Aadhaar number (decision 96), which turned it on. A core module that has parts (Students) is listed as always on, with its parts under it. The switch-off suite (`tests/Feature/Modules/SwitchOffSuiteTest.php`) runs over every optional module in the registry: off, none of its permissions is held, every route answers `module_off`, no engine definition is usable and its scheduled work visits no school; on, all of them are back. It was checked by hand that the suite fails when a route escapes the gate.

**Browser journey (decision 96):** `tests/e2e/full-aadhaar.spec.js`: the School Admin switches the full Aadhaar number on, keeps and shows a student's number, and switches it off for a reason, after which the number is no longer offered. The journey for an optional module (its menu item goes and its address is refused) comes with the first one.

**Giving roles (decision 96):** the rule that nobody gives what they do not hold counts what the giver's own roles hold, including permissions of a module or part that is off here (`PermissionResolver::grantable()`). Otherwise a role with a permission of a module that is off could not be given by anyone.

**For:** letting each school use only the modules it needs. The plan says what a school may use (Section 13); the school's own administrator then switches off what it does not want. A module that is off is off everywhere: screens, API, messages, documents, scheduled work.

### 14.1 What is wrong today

Section 13 decides well whether a feature is on. It does not enforce it for a whole module:

| Gap | What would go wrong |
|---|---|
| Each check is written by hand inside one service (four today) | A module has dozens of routes; one is missed and stays open |
| Permissions do not know about features | With Transport off, `transport.route.edit` still passes on the server; only the menu is hidden |
| Engine registries are global (document types, message templates, workflows, custom field entities, number series, file categories, go-live checks) | A school without Transport still sees Transport's templates and workflows in Settings |
| Scheduled work, queued jobs and listeners are not gated | Reminders and nightly runs keep going for a school that switched the module off |
| No dependency rule | Hostel can be on while Fees, which it bills through, is off |
| No rule for switching off with data | Nobody knows what happens to records, open approvals or unpaid charges |
| The school app can only read overrides | A school administrator has nowhere to record a choice |

### 14.2 The design in one paragraph

A module becomes a declared thing with a key. Everything a module owns (permissions, routes, engine definitions, jobs, listeners, scheduled work, screens) is tied to that key **by where it is declared, not by a check someone must remember to write**. One class, `Modules`, answers "is this module on for this school?", and the platform's own choke points ask it. A module's own code never asks whether it is on.

### 14.3 The manifest

Every folder under `app/Modules/` has a `module.php`:

```php
// app/Modules/Examinations/module.php
return [
    'key' => 'examinations',
    'kind' => 'optional',                    // 'core': always on, never listed as a switch
    'requires' => ['academics'],             // cannot be on unless these are on
    'works_with' => ['attendance', 'fees'],  // used when on; the module does without when off
];
```

- `ModuleRegistry` reads the manifests at start-up and refuses an unknown key, a `requires` cycle, or a core module that requires an optional one.
- Each optional module is automatically a plan flag with the same key, so it appears in the console's plans and overrides (Section 13) with no second declaration. Its label is `plans.features.<key>` as today.
- A module may also have **parts** a school can switch on their own (say, GPS tracking inside Transport). A part is an ordinary flag in the module's `plan_features.php` marked `'school' => true`. Parts and modules use the same switch, the same table and the same rules.
- The platform areas under `app/Platform/` are not modules and are always on.

A module switch is not a setting. "Charge a late fee after 10 days" is a setting inside Fees (settings pages, M4 part E). A switch only says whether the module or part exists for this school.

### 14.4 When a module is on

All three must hold:

1. **Built:** its build switch in `config/features.php` is on, or it has none (decision 52).
2. **In the plan:** the plan's value, replaced by an organization override, replaced by a school override (decision 73, unchanged). An organization with no subscription is not limited.
3. **Chosen by the school:** the school has switched it on, and everything it `requires` is on.

**Everything optional starts off.** A new school chooses its modules in the setup wizard and can change them later in **Settings → Modules**. A module the plan gains later appears there as available, not as on. Core modules are always on and are never listed.

The school's choice is a new school table, `school_feature_periods`: one row for each stretch of time a feature was on (feature, switched on at and by whom, switched off at and by whom, reason). A feature is on while it has a row with no end. The table is therefore both the switch and its history, which is what charging by modules used will need; that pricing belongs to SaaS billing, which is not in any phase yet, so nothing is charged by it today. The school can only choose among what the plan gives. The plan's tables stay read-only to the application role.

`Modules::enabled('transport')` and `Modules::all()` work this out once per request from the entitlement snapshot plus one small query.

### 14.5 Where it is enforced

| What | How it is tied to the module | What happens when off |
|---|---|---|
| Permissions | The file's folder (`app/Modules/Transport/permissions.php`), not the name's first word as today. A permission of a part names it: `'feature' => 'transport_gps'` | `PermissionResolver` leaves them out, in the same place it already leaves out permissions during a support session. So every `can:` route, every policy, `me.permissions`, `v-can` and the menu close together. The role editor does not list them; roles keep their grants for when the module returns |
| Routes | A module's routes are loaded only by its provider's `routes()` helper, which wraps them in `module:<key>` | Refused with 403 and the code `module_off`; a public page (admission form) answers 404. This also covers routes that have no permission, such as a parent's own pages under `member:personal` |
| Engine definitions | A module's provider extends `ModuleServiceProvider`; whatever it defines while it boots is recorded as that module's | Lists for a school leave them out (templates, workflows, custom field entities, series, file categories). Using one is refused: documents, approvals, sequences and uploads throw `ModuleOff`; messaging skips with the reason `module_off`, beside today's `not_in_plan` |
| Scheduled work | Declared with the provider's `schedule()` helper; per-school work already goes through `SchoolFanOut` | The fan-out skips schools where the module is off |
| Queued jobs | The job's namespace (`App\Modules\Transport\…`), read where the tenant context is already put back on the worker (`TenantQueueBridge`) | Dropped with a log line, not failed and retried |
| Listeners | Registered with the provider's `listen()` helper, never `Event::listen` directly | Not called. A withdrawn student still raises `StudentWithdrawn`; Transport's listener is simply skipped |
| Contracts between modules (`ChargePoster`, `DuesCheck`, metrics) | The owner declares the contract together with its answer for "I am off" (no dues, no figures) | A module that `works_with` the owner gets that answer. A module that `requires` the owner can never see it off |
| Go-live checks (decision 79) | Defined in the module's provider | Shown as "not used" and not counted against go-live |
| Screens | `/me` lists module and part keys in `features`, as it lists plan flags today. Routes in `resources/js/modules/<module>/` get `meta.feature` from their folder | Menu items, pages, dashboard cards and report entries of the module are not shown. `session.feature()` and the router guard need no change |
| Mobile app | The same `/me` | The same |

### 14.6 Switching off, and on again

- **Off means hidden and frozen.** No screens, no API, no new records, no messages, no scheduled work. Nothing is deleted or changed (rule 7). Switching on brings everything back as it was.
- **Refused while something needs it.** Switching off Fees while Hostel is on is refused, and the message names Hostel. Switching on Hostel while Fees is off offers both together ("Hostel needs Fees. Switch on both?") and does nothing until the person agrees. Nothing is switched on or off silently on the school's behalf.
- **Unfinished work blocks; everything else warns.** A module declares a `SwitchOffCheck` (like a go-live check) that looks at the school's records and returns two lists, shown before the switch:
  - **Blocks** are work someone started that would be left hanging halfway, where money or a waiting person is involved: an approval still waiting (decide or withdraw it), a batch run in progress (let it finish or cancel it), a payment started and not yet settled, a document run half issued. The switch is refused until each is cleared, and the screen links to each one.
  - **Warnings** are what will stop: reminders, recurring charges, what parents and staff will no longer see, how many records will be frozen. The person reads them and confirms with a reason.
  - A module with no check has nothing in flight and switches off at once.
- **Money coming in is always recorded.** A payment provider's notice for a module that is off is still accepted and recorded, never refused, so no payment is lost. These callback routes are the one exception to the route gate, and the architecture test lists them by name.
- **Money already charged stays owed.** A charge another module posted is a row in the Fees ledger (rule 8), so it stays due and can be collected or cancelled in Fees. Only new charges stop.
- **Issued documents stay verifiable.** The public verification page does not depend on the module.
- **The data can always be taken out.** The school's full export (import and export framework, M4 part F) includes modules that are off.
- **When the plan takes a module away** (downgrade, lapse, override), it is off at once whatever the checks say; console staff see the same blocks as warnings. Work in flight is frozen, not lost: waiting approvals keep their place and their deadline clock stops until the module is back. The school's own choice is left alone, so the module returns as the school had it when the plan includes it again.
- **Who:** `school.module.view` and `school.module.manage` (Principal and School Admin), on **Settings → Modules**. Every change is audited. Support staff signed in as someone may do it; the audit entry names them.

### 14.7 How it is proved

- **Architecture tests:** every folder under `app/Modules` has a manifest; no module route exists outside `routes()`; no module calls `Event::listen` or the scheduler directly; a module uses another module's classes only if the manifest lists it, and then only its contracts and events. This last rule is the dependency check document 05 has been waiting for.
- **One switch-off suite for all modules.** For each optional module in turn: switch it off, then check that every one of its routes is refused, none of its permissions is in `/me`, none of its definitions is in any engine list, its jobs and scheduled work do nothing, and nothing it `works_with` breaks; switch it on and check everything is back. The suite reads the registry, so a new module is covered the day it is added, with no new test.
- **Browser journeys:** the School Admin switches a part on and off (the full Aadhaar number, built, decision 96); with the first optional module, a module is switched off, its menu item goes, its address is refused, and it returns when switched on.
- Until the first optional module exists (Phase 2), the suite runs against a test-only module, as the isolation tests do with their test-only tables, and **Settings → Modules** stayed behind a `modules` build switch, because an empty list is a dead page (rule 2), until the full Aadhaar number gave it a part to switch (decision 96).

### 14.8 What changes in code that exists

Small, and all in the platform: `PermissionRegistry` takes the module from the folder; `PermissionResolver`, `SchoolFanOut`, `TenantQueueBridge`, `Features::all()` and the six engine registries ask `Modules`; `SchoolSetupServiceProvider` extends `ModuleServiceProvider` and gets a manifest (`core`). The four hand-written checks of Section 13 stay; they are limits and channel flags, not modules.

### 14.9 Not settled

- **Charging by modules used.** The on and off periods are recorded from the first day; prices per module and the invoice belong to SaaS billing.
- **Reports across modules.** Each report will declare the modules it reads and is hidden when a required one is off; the rule for a report that merely gets thinner is decided report by report.
- **Organization-wide choice.** A Group Admin switching a module for all their schools at once is left out; the console's organization override already does it on request.

## 15. Search

**Built in Phase 2 M2 part E3 (decision 99).** The search box in the top bar (Ctrl+K or ⌘K).

- **Declared by modules.** `Search::define(new SearchSource('students', ['students.profile.view', 'students.basic.view'], StudentSearch::class, order: 10))` in the module's provider. The provider class implements `SearchProvider::search(string $term, int $limit): list<SearchHit>`, with its own query, so row-level security and the module's rules apply as on its own screens. A `SearchHit` is an ID, a title, a line under it and the screen to open (route name and parameters). Sources belong to their module and are not searched where it is off (Section 14).
- **Asked once.** `GET /api/v1/search?q=` trims the words, needs at least two letters, and asks each source the person may search here (any one of its permissions) for six records; sources that find nothing are left out. `/me` and the sign-in answer list the sources in `search`, worked out from the same permissions, so the screen shows the box only to someone who can find something.
- **Matching.** Case-insensitive `LIKE` on names and numbers, ranked by the module. Not PostgreSQL full-text search, which does not find part of a word; a trigram index or a search engine waits until a school needs it (open decision 16).
- **Sources today:** students (name, regional name, admission number; APAAR ID, PEN and state ID for the whole profile) and guardians with a child at the school (name, mobile number). Staff and receipts come with their modules.
- **Engine shape:** the engine has no permissions or tables of its own, so it needs no service provider; its route is in `routes/api.php`.

