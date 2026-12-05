# 11 – Platform Engines

Phase 0 deliverable 11. The shared services every module uses (SPEC Section 6). Each is built once in Phase 1b, lives under `backend/app/Platform/`, and is used through a small interface. Tables are in document 04, Section 4.

For each engine: what it is for, how a module uses it, and the rules it enforces.

---

## 1. Approval workflow engine

**For:** any action that needs a second person: refunds, concessions, receipt cancellation, vouchers, attendance edits, TC, record corrections, leave, purchases, payroll.

**How a module uses it**

```php
$request = Approvals::request(
    workflow: 'fees.refund',
    subject:  $refund,                 // the record waiting for a decision
    action:   ApproveRefund::class,    // what to run when approved
    payload:  ['amount' => '4650.00', 'mode' => 'neft'],
    amount:   '4650.00',
);
```

The module's record stays in a "pending approval" state. When the last step approves, the engine runs the named Action inside a transaction; on rejection it runs the Action's `rejected()` method.

**Rules**
- The workflow for a key is chosen by conditions (amount, class, fee head). If no step applies (below every threshold) the request is approved at once and still recorded.
- The requester can never approve their own request.
- Steps name a role or a person. If nobody holds the role, the request escalates to the Principal and the School Admin is warned.
- An approver can delegate for a date range (for leave).
- A step not acted on within its time limit escalates as configured, and reminds daily.
- The payload is a snapshot. If the underlying record changed after the request was made, approval fails with "this request is out of date" and must be raised again.
- One "My Approvals" inbox across all modules, on web and mobile, with approve and reject from the notification.
- Every decision is an immutable row and an audit entry.

---

## 2. Custom fields

**For:** the extra fields every school wants on students, staff, guardians, enquiries, and applications.

**How it works**
- A school admin defines a field: label (and label in the regional language), type, options, required or not, whether it shows in lists, whether it is sensitive.
- Values are stored in the entity's `custom_fields` JSON column, keyed by the field's key.
- A trait on the model validates values against the definitions on save. The API returns definitions with the form metadata, so the Vue form renders them without module code.

**Rules**
- Types: text, long text, number, date, single choice, multiple choice, yes/no, file.
- A field's key and type cannot change after data exists; the label can. Removing a field hides it and keeps the data.
- Sensitive custom fields need the entity's sensitive-data permission to view, and are masked in audit logs.
- Custom fields appear automatically in: forms, detail pages, the list column chooser, filters, import templates, exports, and document template merge fields.
- A limit of 50 custom fields per entity per school keeps forms usable.

---

## 3. Document template engine

**For:** every printed or downloadable document: receipts, TCs, certificates, ID cards, report cards, hall tickets, payslips, letters.

**How a module uses it**

```php
$doc = Documents::generate(
    template: 'fees.receipt',
    subject:  $receipt,
    data:     ReceiptData::from($receipt),   // a typed data object, not the model
    number:   $receipt->receipt_no,
);
// $doc->url() gives a short-lived signed URL
```

**How it works**
- A template is HTML and CSS with merge fields (`{{ student.full_name }}`, `{{ amount | inr }}`, `{{ amount | words }}`) and simple loops and conditions. It is rendered with a sandboxed template language, never with PHP or Blade, because schools edit it.
- Each document type publishes a **data contract**: the list of fields available, with sample values. The editor shows these and a live preview with sample data.
- Rendering sends the HTML to Gotenberg, which returns the PDF. Fonts for Latin and Indian scripts are built into the Gotenberg image.
- System default templates ship for every type and board. A school copies one to customise it.

**Rules**
- Templates are versioned. Publishing a change creates a new version; documents already issued keep pointing at the version they used.
- Every issued document stores its data snapshot, its number, and a verification code. The QR code on the document opens a public page that shows only whether it is genuine, its number, date, and the holder's name.
- Documents that are legal records (receipts, TCs, report cards after publish, payslips) are stored as files. Others (ID card proofs, previews) are rendered on demand and cached for a short time.
- Cancelling a document marks it cancelled; the verification page then says so. Nothing is deleted.
- Filters provided: Indian number format, rupees in words (English and regional language), dates as DD/MM/YYYY, masked Aadhaar, image by file ID, QR and barcode.
- Bulk generation runs as a batch with progress, and produces a single merged PDF or a ZIP.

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

**How a module adds an importer:** it writes one class that declares the columns (name, type, required, example, validation rules, lookups) and a `persist(row)` method. The framework does the template, mapping, validation, preview, queueing, error file, and rollback.

**Rules**
- A dry run writes nothing. The live run processes rows in chunks; one bad row never stops the others.
- Lookups are forgiving and reported: "VI", "6", and "Class 6" all match Class 6; dates accept DD/MM/YYYY, DD-MM-YY, and Excel serial dates; mobile numbers are cleaned to ten digits.
- Possible duplicates (same name and date of birth, or same admission number) are shown as warnings for the user to decide.
- Every row records the record it created, so a whole batch can be rolled back. Rollback is refused for records that have since been used (for example a student with a payment).
- Imports of money (opening fee balances, opening account balances) show control totals for the user to confirm before the live run.
- Historical importers (old receipts, old TC numbers, past marks) set the number sequences forward so new numbers continue from the school's last one.

**Export rules**
- Any DataTable can export what is currently filtered, to Excel or PDF, respecting the user's column choices and permissions.
- More than 1,000 rows runs on the queue and delivers a download link.
- Exports containing personal data need `data.export.personal`, are logged with the filter and row count, and the file link expires in 24 hours.

---

## 7. Messaging pipeline

**For:** every message to a parent, student, or staff member, on every channel.

```php
Messaging::to($guardians)                     // people, not phone numbers
    ->about($student)
    ->template('attendance.absent', ['date' => $date])
    ->category(MessageCategory::Transactional)
    ->priority(Priority::High)
    ->send();
```

**What the pipeline does for each recipient**

```mermaid
flowchart TB
    A[Recipient + template] --> B{Opted out of this category?}
    B -- yes --> Z[Skipped, recorded]
    B -- no --> C[Pick language<br/>guardian's preference, else school default]
    C --> D{Quiet hours and not urgent?}
    D -- yes --> W[Held until quiet hours end]
    D -- no --> E[First channel in the school's order<br/>that the recipient can receive]
    W --> E
    E --> F{Wallet has credit?}
    F -- no --> G[Fall to next free channel, alert admin]
    F -- yes --> H[Send through the provider adapter]
    H --> I{Delivered?}
    I -- yes --> J[Record delivery and cost]
    I -- failed or no receipt in time --> K[Next channel in the order]
    K --> F
    I -- number invalid --> L[Flag the number on the guardian record]
```

**Rules**
- Channels: in-app, push, WhatsApp, SMS, voice call, email. Each school sets its order per message category; a typical order for an absence alert is push → WhatsApp → SMS.
- In-app and push are always sent and are free. Paid channels are used according to the order and stop at the first confirmed delivery.
- A template has a version per channel and language. SMS templates carry their DLT template ID and WhatsApp templates their approved name; a paid message cannot be sent with an unapproved template.
- Categories: transactional (OTP, receipts, absence), service (circulars, reminders), promotional. Parents can opt out of promotional and choose channels for service messages; they cannot opt out of safety and emergency messages.
- An emergency broadcast skips quiet hours and goes to all channels at once.
- Sending is throttled per provider. OTPs and payment confirmations use the `critical` queue.
- Every message row records recipient, channel, status, provider reference, units, and cost. Costs are deducted from the school's credit wallet when the provider accepts the message.
- Provider delivery receipts arrive by webhook and update the row.
- A fake driver records messages without sending; it is the only driver in local, CI, and staging.
- The same message to the same recipient about the same subject is not sent twice within a short window (protects against double clicks and retried jobs).

---

## 8. Number sequences

**For:** admission numbers, receipt numbers, TC numbers, voucher numbers, employee codes.

```php
$no = Sequences::next('receipt', entity: $legalEntity, period: $fiscalYear);
// "SMS/27-28/000124"
```

**Rules**
- A number is taken with a row lock inside the caller's transaction, so two users can never get the same number, and a rolled-back transaction does not consume one. This keeps receipt and TC series free of gaps.
- Format is configured per school: prefix, period (financial or academic year), padding, suffix, and reset rule (never, yearly, per period).
- Changing the format affects only future numbers. The next value can be moved forward, never backward.
- Uniqueness is also enforced by a unique index on the owning table.

---

## 9. Files

**For:** every uploaded or generated file.

**Rules**
- Stored in a private bucket under the tenant's path (document 03). The database holds the metadata; no file is ever publicly addressable.
- Upload checks: allowed types per category (for example images and PDF for student documents), a size limit per category, and the real content type, not the file extension.
- Uploads go straight from the browser to storage using a short-lived signed upload URL, then are confirmed with the API, so large files do not pass through PHP.
- A virus-scan hook marks each file pending, clean, or infected. Until it is clean it can be seen only by its uploader.
- Downloads are signed URLs valid for a few minutes, issued only after a policy check on the owning record.
- Images are resized on upload (photo thumbnails for lists and ID cards).
- Storage used is counted per organization for plan limits.

---

## 10. Audit log

**For:** answering "who did what, when, and what did it look like before".

**Rules**
- Models opt in with a trait and list the fields to track. Financial, academic, permission, and personal-data models are always tracked.
- Each entry records the user, the impersonator if any, the action, the record, old and new values of changed fields, a reason where the action required one, the IP address, and the request ID.
- Sensitive fields (Aadhaar, medical, bank details) are recorded as "changed" without the values.
- Also recorded: logins and failures, exports, views of sensitive data, impersonation, permission and role changes, settings changes.
- Entries cannot be changed or deleted by the application.
- School admins can search their own school's log by user, record, action, and date. A record's detail page shows its own history.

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
