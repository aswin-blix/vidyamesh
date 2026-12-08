# 09 – Key Workflows

Phase 0 deliverable 9. The five workflows that cross several modules, each with its states, who acts, and the rules that must hold.

_Updated 05/12/2026: none of these workflows is built yet. The engines they rely on now exist (Phase 1b M1–M2), so the steps below name them: approvals (decision 63), number sequences (decision 55), documents and the verification page (decision 71), and the messaging pipeline (decision 65)._

Common rules for every workflow here:
- A step that says someone "approves" is a workflow in the approval engine, declared by the module (`Approvals::define`). The real work happens only in the handler's `approved()`; while a request waits, the record's key fields cannot change without the request expiring.
- Numbers (admission, receipt, TC) come from `Sequences::next()` inside the same transaction that stores them, so a rollback gives the number back.
- Printed documents (receipts, report cards, TCs) are issued through `Documents::generate()`, which keeps the data snapshot and template version. A wrong document is cancelled with a reason (`Documents::cancel`), never changed; its QR page then says "cancelled".
- Parents and staff are told through the messaging pipeline, in their language, with its quiet hours and fallbacks.

---

## 1. Admission to enrollment

```mermaid
stateDiagram-v2
    [*] --> Enquiry
    Enquiry --> Visit: campus visit booked
    Enquiry --> Application: form submitted
    Visit --> Application
    Enquiry --> Lost: no response / not interested
    Application --> UnderReview: application fee paid, documents uploaded
    UnderReview --> TestScheduled: class needs a test or interaction
    UnderReview --> Offered: no test needed, seat available
    TestScheduled --> Offered: selected
    TestScheduled --> Waitlisted: no seat
    TestScheduled --> Rejected
    Waitlisted --> Offered: seat opens
    Offered --> Admitted: admission fee paid before the offer expires
    Offered --> Lapsed: offer expired
    Admitted --> Enrolled: student record created
    Enrolled --> [*]
```

| Step | Who | What the system does |
|---|---|---|
| Enquiry | Parent (website form), Receptionist, Admission Counselor | Checks for a duplicate (same mobile, or same child name and date of birth); assigns a counselor; schedules a follow-up |
| Application | Parent | Checks age against the class cut-off date; lists required documents for the class and category; collects the application fee as a payment |
| Review | Admission Counselor | Verifies documents one by one |
| Test or interaction | Admission Counselor, teachers | Schedules, records marks, builds a merit list |
| Offer | Principal approves (approval workflow) | Reserves a seat in the seat matrix (general and RTE counted separately); sends the offer with a pay link and an expiry date |
| Admitted | Parent pays | Marks the seat taken |
| Enrolled | One click by School Admin | Creates the student, guardians (reusing an existing guardian if the mobile matches), family link, first enrollment, admission number, fee plan with pro-rata, and parent login; nothing is typed again |

**Rules**
- A seat is reserved at offer and released on lapse or rejection, so a class can never be over-offered.
- Conversion is one transaction. If any part fails, nothing is created.
- The application's documents and custom fields carry over to the student.
- Until Phase 6 exists, students are admitted directly in the Students module; the same conversion Action is used, fed from a form instead of an application.

---

## 2. Fee collection and reconciliation

The posting rules and worked examples are in document 10. This is the operational view.

```mermaid
flowchart TB
    subgraph Setup["Start of year"]
        A[Fee structures approved] --> B[Plans assigned to enrollments]
        B --> C[Demands raised for the year]
    end

    subgraph Daily["Every day"]
        C --> D{How does the parent pay?}
        D -- Counter --> E[Cashier session:<br/>search student, take payment, print receipt]
        D -- App / pay link --> F[Gateway order → webhook → receipt]
        D -- Bank transfer --> G[Virtual account credit or<br/>manual entry with UTR]
        D -- Cheque --> H[Cheque register → deposit → cleared or bounced]
        E --> I[Day-end closing:<br/>count cash, explain difference, deposit]
    end

    subgraph Follow["Follow-up"]
        C --> J[Reminders before and after the due date]
        J --> K[Defaulters list → calls, notices]
        K --> L[Optional block on hall ticket or report card]
    end

    subgraph Recon["Reconciliation"]
        F --> M[Gateway settlement report matched<br/>to orders, next working day]
        I --> N[Bank statement matched<br/>to deposits and transfers]
        H --> N
        G --> N
        M --> O[Nightly checks:<br/>books equal student ledger]
        N --> O
    end
```

| Exception | Handling |
|---|---|
| Wrong amount or wrong student on a receipt | Cashier requests cancellation → Accountant approves → reversing entry; a new receipt is issued |
| Cheque bounces | Allocations reversed, bounce charge raised, parent notified, receipt marked cancelled (bounced) |
| Money debited but payment shows failed | Re-check job queries the gateway after 15 minutes and nightly; payment is completed or the gateway's automatic reversal is recorded |
| Parent pays twice | Second payment goes to advance balance; Accountant is alerted and may refund |
| Settlement amount differs from orders | Settlement flagged "mismatch"; Accountant sees which orders are missing or extra |
| Cash short or over at day end | Recorded with an explanation; reported to the Accountant; never silently adjusted |
| Refund | Request → approval by threshold → Refunds Payable → paid by bank transfer → parent notified |

---

## 3. Exam result publishing

```mermaid
stateDiagram-v2
    [*] --> Setup: assessment scheme, grade scale, schedule
    Setup --> EntryOpen: exam conducted
    EntryOpen --> Submitted: teacher submits a subject's marks
    Submitted --> EntryOpen: verifier returns with a comment
    Submitted --> Verified: second person verifies
    Verified --> Locked: all subjects verified, Exam Controller locks
    Locked --> Moderated: grace or moderation applied (optional, with reason)
    Moderated --> Computed
    Locked --> Computed: results calculated by the rules
    Computed --> Reviewed: class teacher adds remarks, coordinator reviews
    Reviewed --> Approved: Principal approves
    Approved --> Published: on the publish date and time
    Published --> Corrected: marks change approved after publish
    Corrected --> Published: new report card version
    Published --> [*]
```

| Stage | Who | Rules |
|---|---|---|
| Mark entry | Subject Teacher | Only own sections and subjects; grid or Excel import; codes for absent, medical, exempt; cannot exceed the maximum; saved as draft until submitted |
| Verification | Class Teacher, Coordinator, or Exam Controller | Cannot be the person who entered the marks |
| Lock | Exam Controller | After lock, no one can edit without an approved unlock request |
| Compute | System | Weightage, best-of-N, rounding, grade from the scale; pass rules; attendance pulled from the Attendance module; every result stores the rule version used |
| Remarks | Class Teacher | From the remarks bank or free text |
| Approve and publish | Principal | A publish date can be set in advance; before it, parents see nothing |
| Withhold | School Admin, with reason | A student's result is hidden (fee dues if the school enables it, or discipline); the parent sees "result withheld, please contact the school" |
| Correction after publish | Exam Controller requests, Principal approves | The old report card stays on file and is cancelled with the reason "superseded", so its QR page says it is no longer valid; the new version is issued as a new document |

**On publish:** report card PDFs are generated in a batch before the publish time, parents are notified in their language, and the result appears in the app. The tabulation register for the class is produced at the same time.

---

## 4. Year-end promotion and rollover

```mermaid
flowchart TB
    A[Create next academic year<br/>status: planned] --> B[Copy structure:<br/>classes, sections, subjects, fee structures, calendar pattern]
    B --> C[Review and adjust<br/>new sections, fee revision, class teachers]
    C --> D[Promotion decisions per student]
    D --> D1[Promoted → next class]
    D --> D2[Detained → same class]
    D --> D3[Compartment → decided after re-exam]
    D --> D4[Leaving → TC workflow]
    D --> D5[Final-year → alumni]
    D1 & D2 --> E[Section allocation for next year<br/>keep, shuffle, or balance]
    E --> F[Preview: counts per class and section,<br/>students with no decision, students with dues]
    F --> G{Confirm}
    G --> H[Create next-year enrollments<br/>roll numbers, subject choices carried or reset]
    H --> I[Assign fee plans, raise demands;<br/>earlier years' unpaid dues stay in their year as arrears]
    I --> J[Activate the new year on its start date]
    J --> K[Close the old year: read-only]
```

**Rules**
- Promotion never edits an enrollment's year details. It marks this year's enrollment "promoted", "detained" or, for the school's last class, "completed" (the student becomes an alumnus), keeps its class, section and roll number, and creates a new enrollment row for next year, linked to the old one (`promoted_to_enrollment_id`).
- **As built (decision 108):** Students → **Year-end promotion** (`students.promotion.manage`: Principal, School Admin) walks the steps: the next year (the first that starts after this one ends), copying this year's sections, class subjects, batches and teachers into it (the screens' own copy actions), each section's promotion page, then opening the next year, making it current and closing this one. A section's page proposes the usual decision for every student (promote to the section of the same name in the next class, or the only one; pass out in the last class); the office changes the exceptions, leaves some to decide later, and saves. The new enrollment takes the next year's start as its joining date, no roll number, the house if not archived, and the subject choices the new class offers in the same group. Each save is a `promotion_batches` row with its `promotion_decisions`, listed on the page and taken back as a whole, with a reason, until a new enrollment has a roll number, an event (house, subjects, section, batch) or has left, or an alumnus has a TC; the new enrollments are then cancelled, never deleted. A student who passed out can still be given a TC. Not yet: a compartment decision (decided after a re-exam: until then "decide later"), section balancing, the dues column (with Fees), fee plans (Phase 4), and carrying attendance-based checks (with attendance).
- Before Phase 5 exists, decisions are manual and in bulk (all promoted, then mark exceptions). From Phase 5, the default decision comes from the final result and can be overridden with a reason.
- The run is a batch with a preview and can be undone as a whole until next-year data (attendance, payments) exists for those students.
- Arrears are not copied into the new year (decision 119): an unpaid due of the old year stays in its year with its one history, the student's fee page of the new year lists it under Arrears, and payments settle it with the new year's dues in the school's order. The books are unaffected: the receivable already exists.
- Staff allocations, timetables, and section class teachers are not copied blindly; the wizard lists them for confirmation.
- Closing a year makes its academic data read-only. Corrections after closing need the Principal's approval and are audit-logged.
- Two years can be open at once (old year finishing exams while new-year fees are collected). Every screen shows which year is selected.

---

## 5. Transfer Certificate issuance

```mermaid
stateDiagram-v2
    [*] --> Requested: parent service request or office entry
    Requested --> Clearance: checks start
    Clearance --> Blocked: dues, unreturned books, or assets
    Blocked --> Clearance: cleared or overridden with reason
    Clearance --> Drafted: all clear
    Drafted --> Approved: Principal approves
    Approved --> Issued: TC number taken, PDF generated, register entry made
    Issued --> Cancelled: error found, approved cancellation
    Cancelled --> Drafted: corrected TC issued with a new number
    Issued --> [*]
```

| Step | Detail |
|---|---|
| Request | Reason for leaving, last date of attendance, where the student is going, the TC's language; asked for by the office from the student's page (`students.leaving.manage`, decision 107). A parent's request from the app comes with the parent app |
| Clearance | Automatic checks: fee dues (Fees), books on loan (Library), transport and hostel allocations, assets held, pending exam results. Each module answers through a contract, added with that module. None is built yet (decision 107): the Principal decides with what they know |
| Draft | Filled from records: names as in the admission register (including the regional-script name), parents, date of birth in figures and words, admission date and class, the last class, section and medium, subjects, state student ID (EMIS number in Tamil Nadu), PEN and APAAR ID. Typed by the office: whether qualified for promotion, conduct, and working days and days present until attendance is kept here (decision 107) |
| Approve | Principal, through the workflow `students.transfer_certificate`; the records' part of the draft is kept with it and is the request's fingerprint, so a change while it waits makes it out of date |
| Issue | TC number from the series (`Sequences::next`); PDF from the state or board template with QR code (`Documents::generate`); entry in the TC register; student status becomes "transferred"; enrollment closed with the leaving date (a student who left already keeps their leaving date); parent login keeps read access to past receipts and report cards |
| Refund | A caution deposit refund is started automatically (document 10, example 3), once Fees exists (Phase 4a) |
| Cancel | Asked for with a reason and approved by the Principal (workflow `students.tc_cancellation`). A TC is never deleted. A cancelled TC keeps its number, is marked cancelled in the register with the reason (`Documents::cancel`), and its QR page says "cancelled". A corrected TC is asked for again and takes a new number |
| Duplicate | Issued as "Duplicate" with the original number and a new issue date, on request with a fee. Not built yet; it comes with Fees, for the fee |

**State portal note (Tamil Nadu):** schools also record the transfer in the state's EMIS system. Vidyamesh does not write to EMIS; it shows the EMIS number and the fields in the order EMIS asks for them, so the office can enter them quickly. *(Confirm current EMIS process during Phase 2.)*
