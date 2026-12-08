# 05 – Module Dependencies

Phase 0 deliverable 5. Which modules depend on which. An arrow from A to B means "A needs B to exist".

_Updated 05/12/2026 to match what is built (Phase 1a, Phase 1b M1–M2) and decisions 63–65, 71._

The architecture tests (`tests/Arch/ArchTest.php`) enforce this diagram: `App\Platform` never uses `App\Modules`, and `App\Integrations` uses neither. Between business modules, each module's `module.php` is the diagram (decision 80): the registry refuses a circle of requirements, and `tests/Feature/Modules/ModuleRulesTest.php` refuses a module that uses another one its manifest does not name, or uses more of it than its `Contracts` and `Events` (a core module is always on, so no manifest names it: its `Contracts` and `Events` may be used and its `Models`, and the `Enums` they are cast to, read by any module; decisions 113 and 116).

## 1. Diagram

```mermaid
flowchart BT
    subgraph Foundation["Platform foundation"]
        TEN[Tenancy]
        IDN[Identity]
        ACC[Access and roles]
        ENG["Engines: approvals, custom fields, documents,<br/>messaging, imports, sequences, files, audit"]
        CON["Super Admin console"]
    end

    SET[School Setup]
    STU[Students]
    GUA[Guardians]
    STF[Staff]

    BKS[Books]
    ACT[Accounting]
    FEE[Fees]
    ATT[Attendance]
    COM[Communication]

    ACA[Academics and Timetable]
    HW[Homework]
    EXM[Examinations]

    ADM[Admissions]
    TRN[Transport]
    HOS[Hostel]
    LIB[Library]
    INV[Inventory and Purchase]
    FO[Front Office]
    PP[Pre-primary]
    PAY[HR and Payroll]
    WEB[Website]
    REP[Reports]

    IDN --> TEN
    ACC --> IDN
    ENG --> ACC
    CON --> ENG
    SET --> ENG
    STU --> SET
    GUA --> STU
    STF --> SET

    BKS --> SET
    ACT --> BKS
    FEE --> STU
    FEE --> GUA
    FEE --> BKS
    ATT --> STU
    ATT --> STF
    COM --> GUA
    COM --> STF

    ACA --> STF
    ACA --> STU
    HW --> ACA
    EXM --> ACA
    EXM --> ATT
    EXM --> FEE

    ADM --> STU
    ADM --> FEE
    TRN --> FEE
    HOS --> FEE
    LIB --> FEE
    LIB --> STF
    INV --> BKS
    INV --> STF
    FO --> GUA
    FO --> STF
    PP --> ATT
    PAY --> STF
    PAY --> BKS
    PAY --> ATT
    WEB --> ADM
    REP --> FEE
    REP --> EXM
    REP --> PAY
```

## 2. Dependencies in words

### 2.1 Foundation (built)

The foundation lives in `app/Platform/<Area>`. Built so far: Tenancy, Identity, Access, Audit, Sequences, Files, Approvals, CustomFields, Messaging, Documents, Console (Super Admin, part A) and System (health check, feature flags from `config/features.php`, decision 52). Imports arrive with school setup (Phase 1b M4).

| Area | Depends on | Why |
|---|---|---|
| Identity | Tenancy | Memberships belong to an organization or school; the identity store is the only code outside the console that uses the platform connection (decision 37) |
| Access | Identity, Tenancy, Audit | Roles are held through memberships (decision 44); role changes are audited |
| Engines | Access, Tenancy, Audit | Every engine checks permissions and writes to the audit log |
| Console | Tenancy, Identity, Access, Audit | Creates organizations, schools and domains through the platform connection (decision 72) |

### 2.2 Business modules (not built yet)

| Module | Depends on | Why |
|---|---|---|
| School Setup | Foundation | Academic years, classes, legal entities |
| Students | School Setup | A student is enrolled in a year, class, and section. Works with Staff (what a teacher teaches, decision 103) and Guardians (the parents of imported students, decision 104) |
| Guardians | Students | Guardians are linked to students. Offers `StudentGuardians` for students another module adds (the student importer, decision 104), parents' names for the TC (decision 107) and for the registers (`parentsOf`, decision 109) |
| Staff | School Setup | Departments, sections they teach |
| Books | School Setup | Books belong to a legal entity; campuses are cost centres (decision 110) |
| Accounting | Books | Vouchers, statements, reconciliation and closing work on the books |
| Fees | Students, Guardians, Books | Demands are raised on students, paid by guardians, posted to the books |
| Attendance | Students, Staff | Teachers mark enrolled students |
| Communication | Guardians, Staff | Audiences are built from people and classes |
| Academics | Staff, Students | Timetable joins sections, subjects, teachers |
| Homework | Academics | Set by subject and section |
| Examinations | Academics, Attendance, Fees | Report cards show attendance; hall tickets can be blocked for defaulters |
| Admissions | Students, Fees | An application becomes a student; application fee is a payment |
| Transport, Hostel, Library | Fees | They raise charges through the charge posting API |
| Inventory and Purchase | Books, Staff | Purchases post to the books; assets are assigned to staff |
| HR and Payroll | Staff, Books, Attendance | Loss of pay comes from attendance; salaries post to the books |
| Pre-primary | Attendance | Daily reports and check-in build on attendance |
| Front Office | Guardians, Staff | Gate pass checks pickup persons; visitors meet staff |
| Website | Admissions | Hosts the public admission form |
| Reports | Everything it reports on | Reads only; never writes |

## 3. How modules talk without depending on each other

Some needs run against the arrows. They are met with contracts and events so that no cycle appears.

| Need | How it is done |
|---|---|
| Any module must send a message | It calls the Messaging engine in the foundation, not the Communication module |
| Library, Transport, Hostel, Front Office must charge a student | They call the `ChargePoster` contract owned by Fees |
| Fees, Payroll, Inventory must post to the books | They call the `Postings` contract of the core module Books with its posting events, inside their own transaction; the rules in Books write the journal (decisions 110, 115) |
| Fees must block a hall ticket | Examinations asks Fees through a `DuesCheck` contract; Fees knows nothing about exams |
| Attendance marked absent → message | Attendance raises `StudentMarkedAbsent`; a listener in the Attendance module sends the alert through the Messaging engine. The listener cannot live in the engine, because Platform code never uses business modules (architecture test). |
| Student withdrawn → stop transport, hostel, library | Students raises `StudentWithdrawn`; each module listens and closes its own allocation |
| Dashboards need numbers from many modules | Each module exposes read-only "metrics" query classes; the dashboard calls them |
| A module needs approval (concession, refund, TC) | The module declares a workflow in its provider with a handler class of its own (`Approvals::define`); the engine calls the handler's `approved()` or `rejected()`. The engine knows only the contract (decision 63). |
| A module issues a document | It declares a document type in its provider (`DocumentTypes::define`) and calls `Documents::generate()` (decision 71) |
| A module's records take custom fields | It registers the entity in its provider (`CustomFields::entity`) (decision 64) |
| Messages to guardians | The Guardians module registers a `guardian` recipient kind with the messaging engine (decision 65); the engine resolves recipients only through that registry |

## 4. Build order that follows from this

Foundation → School Setup → Students, Guardians, Staff → Books → Fees → Attendance, Communication → Academics, Homework → Accounting statements → Examinations → the rest.

This is the order in `PLAN.md`. Fees comes before attendance in the plan for a business reason (a school will not switch without fee collection), and the diagram shows nothing technical stops that order.

## 5. Which modules a school can switch off

**Status: confirmed by the product owner on 05/12/2026 (decision 80; design in document 11, Section 14). Each module's manifest carries its row when the module is built.**

A **core** module is always on. An **optional** module starts off, and is on when the plan includes it and the school has switched it on. **Requires** is a hard need: the module cannot be on without it. **Works with** is a soft one: the module uses it when it is on and does without when it is off. The table in Section 2.2 does not yet tell the two apart; this one does.

| Module | Kind | Requires | Works with | Without the "works with" module |
|---|---|---|---|---|
| School Setup | core | | | |
| Students | core | | | |
| Guardians | core | | | |
| Staff | core | | | |
| Books | core | | | |
| Accounting | optional | | | |
| Fees | optional | | | |
| Attendance | optional | | | |
| Communication | optional | | | |
| Academics | optional | | | |
| Homework | optional | Academics | | |
| Examinations | optional | Academics | Attendance, Fees | Report cards leave attendance out; hall tickets are never held back for dues |
| Admissions | optional | | Fees | No application fee is taken |
| Transport | optional | Fees | | |
| Hostel | optional | Fees | | |
| Library | optional | | Fees | Fines are recorded in the library and not charged to the student's ledger |
| Inventory and Purchase | optional | | | |
| HR and Payroll | optional | | Attendance | Loss of pay is entered by hand |
| Pre-primary | optional | Attendance | | |
| Front Office | optional | | | |
| Website | optional | | Admissions | No public admission form |
| Reports | core | | every module | Shows only the reports of modules that are on |

A core module is never named under Requires, since it is always there.

**Fees stands on its own.** A school can run its term fees (structures, term-wise installments, receipts) without using Accounting. The journal still gets every receipt from the first day (decision 4), because the books are the core module **Books** (decision 110): each legal entity's chart of accounts from the template, its fiscal years and months, the journal and the service that posts to it, and the posting rules (Phase 4a M1 part B, decision 115). It is a module and not a platform engine because it reads School Setup's legal entities and bank accounts, which platform code may not. The optional Accounting module is the bookkeeper's side: vouchers, statements, bank reconciliation and closing. A school that switches it on later finds its books already complete. The same holds for Inventory and Payroll.
