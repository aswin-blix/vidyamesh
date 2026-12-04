# 05 – Module Dependencies

Phase 0 deliverable 5. Which modules depend on which. An arrow from A to B means "A needs B to exist". The architecture tests fail the build on any dependency that is not in this diagram, and on any cycle.

## 1. Diagram

```mermaid
flowchart BT
    subgraph Foundation["Platform foundation"]
        TEN[Tenancy]
        IDN[Identity]
        ACC[Access and roles]
        ENG["Engines: approvals, custom fields, documents,<br/>messaging, imports, sequences, files, audit"]
    end

    SET[School Setup]
    STU[Students]
    GUA[Guardians]
    STF[Staff]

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
    SET --> ENG
    STU --> SET
    GUA --> STU
    STF --> SET

    ACT --> SET
    FEE --> STU
    FEE --> GUA
    FEE --> ACT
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
    INV --> ACT
    INV --> STF
    FO --> GUA
    FO --> STF
    PP --> ATT
    PAY --> STF
    PAY --> ACT
    PAY --> ATT
    WEB --> ADM
    REP --> FEE
    REP --> EXM
    REP --> PAY
```

## 2. Dependencies in words

| Module | Depends on | Why |
|---|---|---|
| School Setup | Foundation | Academic years, classes, legal entities |
| Students | School Setup | A student is enrolled in a year, class, and section |
| Guardians | Students | Guardians are linked to students |
| Staff | School Setup | Departments, sections they teach |
| Accounting | School Setup | Books belong to a legal entity; campuses are cost centres |
| Fees | Students, Guardians, Accounting | Demands are raised on students, paid by guardians, posted to the books |
| Attendance | Students, Staff | Teachers mark enrolled students |
| Communication | Guardians, Staff | Audiences are built from people and classes |
| Academics | Staff, Students | Timetable joins sections, subjects, teachers |
| Homework | Academics | Set by subject and section |
| Examinations | Academics, Attendance, Fees | Report cards show attendance; hall tickets can be blocked for defaulters |
| Admissions | Students, Fees | An application becomes a student; application fee is a payment |
| Transport, Hostel, Library | Fees | They raise charges through the charge posting API |
| Inventory and Purchase | Accounting, Staff | Purchases post to the books; assets are assigned to staff |
| HR and Payroll | Staff, Accounting, Attendance | Loss of pay comes from attendance; salaries post to the books |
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
| Fees, Payroll, Inventory must post to the books | They raise domain events; the Accounting posting service listens and writes the journal |
| Fees must block a hall ticket | Examinations asks Fees through a `DuesCheck` contract; Fees knows nothing about exams |
| Attendance marked absent → message | Attendance raises `StudentMarkedAbsent`; a listener in the Messaging engine sends the alert |
| Student withdrawn → stop transport, hostel, library | Students raises `StudentWithdrawn`; each module listens and closes its own allocation |
| Dashboards need numbers from many modules | Each module exposes read-only "metrics" query classes; the dashboard calls them |

## 4. Build order that follows from this

Foundation → School Setup → Students, Guardians, Staff → Accounting core → Fees → Attendance, Communication → Academics, Homework → Accounting statements → Examinations → the rest.

This is the order in `PLAN.md`. Fees comes before attendance in the plan for a business reason (a school will not switch without fee collection), and the diagram shows nothing technical stops that order.
