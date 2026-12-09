# 10 – Fee Ledger and Accounting Design

Phase 0 deliverable 10. How fees are raised, collected, and recorded in the books, with worked examples in rupees.

_Updated 05/12/2026: nothing in this document is built yet (Phase 4a). The engines it relies on now exist, so the text names them: number sequences (decision 55), approvals (decisions 62, 63), documents (decision 71) and messaging (decision 65)._

> **Review needed.** A chartered accountant who audits school trusts must review Sections 5 to 8 before Phase 4a is built. The chart of accounts and the posting rules follow common practice but have not been reviewed by one.

## 1. Two records, kept in step

| Record | Answers | Detail level |
|---|---|---|
| **Student ledger** (`fee_demands`, `demand_adjustments`, `payments`, `payment_allocations`) | What does this student owe, for what, since when? What did each payment settle? | One row per student, fee head, and installment |
| **Books of account** (`journal_entries`, `journal_lines`) | What are the entity's income, cash, bank, receivables, and liabilities? | Double-entry lines per account |

The student ledger is the working record for the fee office. The books are the financial record for the auditor. Every change to the student ledger that has a financial effect raises an event, and the **accounting posting service** turns that event into a balanced journal entry **in the same database transaction**. They cannot drift apart, and a nightly job proves it (Section 9).

## 2. Life of a fee

```mermaid
flowchart LR
    A[Fee structure<br/>per class and year] --> B[Student fee plan<br/>assigned at enrollment]
    B --> C[Demands<br/>one per head and installment]
    X[Charges from other modules<br/>library fine, bus fee] --> C
    C --> D[Adjustments<br/>concession, waiver]
    C --> E[Payment]
    E --> F[Allocation<br/>to demands]
    F --> G[Receipt]
    E --> H[Advance balance<br/>if overpaid]
    C --> I[Late fee demand<br/>if overdue]
    E --> J[Refund<br/>by approval]
```

## 3. Rules

### 3.1 Demands
- Assigning a fee structure to an enrollment creates all the year's demands at once, each with a **due date** and an **accrual date** (the first day of the period it covers).
- A demand's `amount` never changes after it is raised. It is reduced only by `demand_adjustments` (concession, waiver, write-off, reversal), each with a reason and, above the school's threshold, an approval. Approvals go through the approval engine: the fee module declares the workflows with their amount thresholds, each school can change the steps, and the adjustment is written only in the handler's `approved()` (decision 63). Fee concessions are the engine's first real workflow, and turn on the `approvals` flag.
- Outstanding on a demand = `amount − adjusted_amount − paid_amount`.
- A change to a fee structure during the year creates or reverses *future* demands only. Demands with any payment against them are never recalculated.
- Charges from other modules arrive through the charge posting API as demands with `source = charge`. Built in Phase 4a M3 part B (decision 117), with charges by hand (`fee_charges`) on the same path: owed in the year holding the day charged, in the books that day, once per source, cancelled only while unpaid.
- Built in Phase 4a M3 part A (decision 116): `Fees\Demands\Demands` raises a demand for each installment the plans charge (Section 3.2a), and follows every change to the plans, optional fees and concessions while nothing is paid on a demand: one no longer charged, or charged another amount, is cancelled with a reason (and raised again at the new amount); a demand with a payment is left as it is. A demand is put in the books when its accrual date comes (Section 5.1), dated that day, or the day it was raised when later, so nothing is posted into a past month; a nightly run at 03:00 posts those whose day has come and retries any that could not be posted (no basis chosen, no open month). A demand that accrues before the entity's books start is in the opening balances and posts nothing.
- **Opening balances** (decision 119): what a student owed before the school moved to Vidyamesh is imported (`fee_opening_balances` importer, `fees.opening.import`) as a due of their current-year enrollment, `source = opening`, due and accruing on the day it fell due, which must be before the books of the head's entity start: it is in those books' opening balances and Fees posts nothing for it. Payments settle it like any due; taking the import back cancels it while nothing is paid on it.
- **Arrears** (decision 119): a due of an earlier year that is still to be paid stays in its year. The student's page of a later year lists it under Arrears, and payments settle it with that year's dues, in the school's order (Section 3.5). Nothing is copied into the new year.

### 3.2 Pro-rata for mid-year admission
Default method: by month, counting the joining month in full. One-time heads (admission fee, caution deposit) are never pro-rated; a head is pro-rated only if `is_pro_rated` is set. Built in Phase 4a M2 part C (decision 113, `Fees\Plans\PlanCharges`): an installment whose period ended before the joining month is not charged; one the joining month falls in is charged for the months from it to the period's end over the months of the period, rounded to the rupee, half up; later ones in full. Other heads are charged in full, whenever the student joins.

### 3.2a Which structures a student is under
Each student's year has fee plans (`student_fee_plans`, decision 113): an approved structure applies to them from a day and, when it stops applying, until a day. An installment belongs to the plan whose days hold its accrual date, so a change applies forward only: a section or stream change, a re-admission, an RTE change or an approved revision ends the old plan the day before and starts the new one that day; installments that accrued earlier stay with the old plan. A student who leaves is charged what accrued up to the day they left. A plan ended before it began (an admission corrected on its first day) charges nothing, and the next plan takes its place from the start. Optional heads are charged only while the student takes them (`student_fee_options`). Demands are raised from these plans (decision 116, Section 3.1).

### 3.3 Concessions
- A percentage or fixed amount, on one head or on all eligible heads, valid for a period.
- Applied when demands are raised, as an adjustment row against each demand. If granted later, it applies to unpaid demands from its start date.
- Several concessions on one demand apply in a fixed order (fixed amounts, then percentages on the remaining amount) and can never take a demand below zero.
- Built in Phase 4a M2 part D (decision 114): `student_concessions` per enrollment, asked through the `fees.concession` workflow (Principal from ₹5,000 off the student's year; below it approved at once), a fixed amount taken off each installment it covers, covering installments whose accrual date falls in its days, ended after a last day rather than changed. `PlanCharges` applies them in the order above; the students' fees screens show each installment's concession and what is left. Each approved concession's share of a demand is an adjustment row (decision 116); when its share changes (another concession comes first, or it ends), the row is reversed by another and a new one added. On a demand already in the books the adjustment posts that day (Dr Fee Concessions, Cr Fees Receivable) and a reversal reverses its entry. A concession's adjustment is capped at what payments, waivers and write-offs leave on the demand (decision 117).

### 3.4 Late fees
- Modes: flat, per day, or slab, with grace days and a cap per installment.
- A per-day late fee is *shown* as an estimate while it grows, and becomes a real demand (on the school's fine head) when the overdue installment is paid in full, or when the school runs "assess late fees".
- Waiving a late fee is an adjustment that needs approval.
- Built in Phase 4a M3 part B (decision 117): the school runs "assess late fees" (**Charge late fees now**) when it chooses; each overdue due from the structures on a recurring or one-time head (never a deposit) with something left to pay gets a `late_fee` due on the rule's fine head, owed and due that day; run again, a grown fee replaces one with nothing paid or taken off. Charging on full payment comes with payments (part C). Waivers (fines and charges; another Accountant above ₹500) and write-offs (any due; the Principal, always) are `demand_waivers`, and only an approval adds the adjustment.
- No late fee is charged until a school configures a rule.
- Built in Phase 4a M2 part D (decision 114): `late_fee_rules`, one rule a fee head a year; per day counts the days after the grace days; a slab charges the amount of the highest slab the days late exceed; `Fees\Support\LateFees::amount()` works it out. Charging and waiving are built in M3 part B (decision 117).

### 3.5 Payments and allocation
- One payment belongs to **one legal entity**. If a parent pays heads of two entities at the counter in one visit, the cashier screen creates two payments and two receipts in one step. Online, the parent pays each entity separately unless the gateway account uses split settlement.
- Allocation order is configurable. Default: **oldest due date first; within the same due date, lower `allocation_priority` number first.** The cashier may override the allocation if they hold that permission.
- A **family payment** is allocated across siblings by the same rule, treating all their demands as one list. Receipts are issued per student or as one family receipt, by school setting.
- Money left after all open demands are settled goes to the student's **advance balance**. It is applied automatically to the next demand when that demand becomes due.
- Allocation runs inside a transaction that locks the student's (or family's) open demands in a fixed order, so two cashiers or a cashier and a webhook cannot both settle the same demand.
- Built in Phase 4a M3 part C (decision 118): `Fees\Payments\Payments` records a payment for one entity, holding the students' rows and then their open dues; applies the advance balance first; settles the dues fallen due by the day received in the school's order (`fee_settings`), or as chosen; keeps the rest as the first student's advance; and posts one `PaymentReceived` a student. An idempotency key makes a second submit answer the same payment. A nightly run (03:15) applies advance balances to dues that have fallen due. Money received before the entity's books start is in the opening balances and posts nothing. The counter (M4) and the gateway (M5) call it; receipts come with the counter.

### 3.6 Receipts
- One receipt for each payment, a family's too (decision 120): it names every child the money went to, with a line for each due it settled and one for what is kept as advance.
- Numbered per legal entity and financial year from `number_sequences` (series `fees.receipt`, `R/26-27/00001`): `Sequences::next('fees.receipt', entity: $legalEntityId, period: '26-27')` inside the payment's transaction, with the series reset per period (decision 55). The counter takes the payment and issues the receipt in one transaction, so a number is never used without a payment, nor a payment left without a receipt. `number_sequences.legal_entity_id` has a foreign key to `legal_entities`, composite with the organization (decision 79).
- A receipt stores a snapshot of everything printed on it. Reprinting shows exactly what was issued, even if the student's class or the template changed later. The PDF is issued through the document engine, which keeps the data snapshot, the template version and a verification code (decision 71). The receipt's PDF is not stored: it is drawn again from the snapshot and the template version each time it is opened, so issuing it at the counter does not wait for the PDF service (decision 120).
- Cancelling a receipt needs approval and a reason (decision 121): the Cashier asks about a receipt of their own sessions, or the Accountant about any; another Accountant approves (the Principal when nobody else holds the role). Approved, in one transaction: each allocation is taken back by a row of the opposite amount, so the dues' paid amounts and statuses follow; what the payment left as advance is taken back by a `reversal` entry; each of its journal entries (one a student) is reversed on the day; the receipt is cancelled and its document with the same reason (`Documents::cancel`), so its QR page says "cancelled". The number is never reused.
- It is refused while the advance the payment left has been used since (the balance is less than it), and when it paid a due before the due accrued and the due has accrued since (reversing it would need the accrual entry moved): the Accountant corrects those by hand.
- The family is told of every counter payment by message (`fees.receipt_issued`, transactional: email, SMS, WhatsApp as each can be reached) to the guardian who paid, or else those who pay the student's fees, with the link where anyone can check the receipt. It can be sent again from the receipts list.

### 3.6a Cheques and demand drafts
Built in Phase 4a M4 part C (decision 122).
- Every payment by cheque or draft has a row in the cheque register, written with the payment. The counter asks for the bank it is drawn on and the date on it. A cheque may be post-dated up to 90 days. A cheque dated more than three months before the day it is received is stale and is refused. The number is the payment's reference, and the receipt prints the bank and date with "subject to realisation".
- The money goes to **Cheques in Hand** when it is received (Section 5). The dues are settled at once, as for any payment.
- **Deposit:** the Accountant (`fees.cheque.manage`) deposits cheques in hand into a bank account of their entity on a day. A cheque can be deposited from its own date and from the day it was received. Nothing is posted, because the money stays in Cheques in Hand until it clears. A cheque cannot be deposited while a cancellation of its receipt waits for approval.
- **Cleared:** on or after the deposit day, the `ChequeCleared` entry moves the amount from Cheques in Hand to the bank account. Its source is the cheque, and it is posted only when the payment is in the books.
- **Bounced:** on or after the deposit day, with the bank's reason. The payment is taken back exactly as for a cancelled receipt (`Fees\Payments\Reversals`): allocations, advance and journal entries reversed on the bounce day. The receipt and its document are cancelled with "Cheque … bounced: reason". The school's bounce charge (`fee_settings`: a fine or charge head, usually "Cheque Bounce Charge" on 4310, and an amount) is raised on the student the payment was for, through the charge posting API. The Accountant can change the amount, or charge nothing, for one cheque. The family is told (message `fees.cheque_bounced`, transactional: email, SMS, WhatsApp) with what is now due.
- **Refusals:** a bounce is refused in the same rare cases as a cancellation (the advance it left has been used, or a due it paid early has accrued since); the Accountant then corrects it by hand. A receipt whose cheque is in the bank cannot be cancelled; it waits for the bank. Once the cheque has cleared, the money is given back as a refund (M6). A receipt cancelled while its cheque is in hand returns the cheque.
- **Who sees:** those who see every receipt (`fees.cheque.view`: Accountant, Principal, Auditor) see every cheque. A Cashier sees the cheques of their own sessions.

### 3.7 Rounding
- All amounts are in rupees and paise: `NUMERIC(14,2)` in the database, `brick/money` in PHP, decimal strings in the API (decision 62). Never floats.
- When a yearly amount is split into installments, each is rounded down to the rupee and the remainder is added to the last installment.
- Percentage concessions are rounded to the nearest rupee, half up.

## 4. Chart of accounts template

Seeded for each legal entity when its books are set up, and editable (decision 110; the template is `app/Modules/Books/chart_template.php`). Codes are suggestions.

| Code | Account | Kind | System key |
|---|---|---|---|
| 1000 | **Assets** | group | |
| 1110 | Cash in Hand – Fee Counter | asset | `cash` |
| 1120 | Petty Cash | asset | `petty_cash` |
| 1210 | Bank Accounts (group) | asset | `bank_group` |
| 1211… | one account per bank account of the entity, named by bank and last four digits | asset | `bank:{id}` |
| 1310 | Cheques in Hand | asset | `cheques_in_hand` |
| 1320 | Payment Gateway Clearing (group; one account per gateway account, opened when the account is connected, or before its first posting if the books are set up later; decision 124) | asset | `gateway_group`, then `gateway_clearing:{id}` |
| 1410 | Fees Receivable | asset | `fees_receivable` |
| 1420 | RTE Reimbursement Receivable | asset | `rte_receivable` |
| 1510 | Fixed Assets (group) | asset | |
| 2000 | **Liabilities** | group | |
| 2110 | Advance Fees from Students | liability | `advance_from_students` |
| 2120 | Fees Received in Advance (not yet earned) | liability | `unearned_fees` |
| 2130 | Caution / Security Deposits | liability | `caution_deposits` |
| 2140 | Refunds Payable | liability | `refunds_payable` |
| 2210 | Statutory dues (PF, ESI, PT, TDS) | liability | |
| 2310 | Sundry Creditors | liability | |
| 3000 | **Funds** | group | |
| 3110 | General Fund | fund | `general_fund` |
| 3120 | Corpus Fund | fund | |
| 4000 | **Income** | group | |
| 4110 | Tuition Fees | income | from fee head |
| 4120 | Admission Fees | income | from fee head |
| 4130 | Transport Fees | income | from fee head |
| 4190 | Other Fees (one per fee head as needed) | income | from fee head |
| 4210 | Late Fees and Fines | income | `late_fees` (a late fee rule's head may name another) |
| 4310 | Cheque Bounce Charges | income | `bounce_charges` |
| 4910 | Fee Concessions and Scholarships (shown as a deduction from income) | income (contra) | `fee_concessions` |
| 5000 | **Expenses** | group | |
| 5110 | Salaries and Wages | expense | |
| 5510 | Payment Gateway Charges | expense | `gateway_charges` |
| 5520 | Bank Charges | expense | |
| 5910 | Bad Debts Written Off | expense | `bad_debts` |

Each fee head names its own income account. System keys are resolved through `account_mappings`, so an entity can rename or renumber accounts without breaking posting rules. Only keys ending in `_group` name a group; every other key names an account that can be posted to, and that account cannot be made inactive.

## 5. Posting rules

Rules are written in code and tested. The accounts they use come from fee heads and account mappings. Every entry is tagged with the campus as cost centre, and every line on a student's balance (receivable, advances, deposits, refunds payable) carries the student as party. Built in Phase 4a M1 part B (decision 115) as these tables write them, ahead of the accountant's review (Section 12): modules post through `Books\Contracts\Postings`, one rule per event in `Books\Posting\Rules`, and the worked examples below run as tests on both bases. A payment for a demand not yet accrued is held in Fees Received in Advance and released when the demand accrues; on cash basis an approved refund posts only what it sets off against demands, and the rest when it is paid.

### 5.1 Accrual basis

| Event | Debit | Credit |
|---|---|---|
| Demand reaches its accrual date | Fees Receivable | Income account of the fee head |
| Demand for a refundable deposit | Fees Receivable | Caution Deposits |
| Concession or waiver | Fee Concessions | Fees Receivable |
| Write-off | Bad Debts Written Off | Fees Receivable |
| Late fee assessed | Fees Receivable | Late Fees and Fines |
| Cash or counter UPI received | Cash / Bank | Fees Receivable |
| Cheque received | Cheques in Hand | Fees Receivable |
| Cheque cleared | Bank | Cheques in Hand |
| Cheque bounced | Fees Receivable | Cheques in Hand |
| Bounce charge raised | Fees Receivable | Cheque Bounce Charges |
| Online payment succeeds | Gateway Clearing | Fees Receivable |
| Gateway settles to bank | Bank (net) and Gateway Charges (fee and its GST) | Gateway Clearing (gross) |
| Payment allocated to a demand not yet accrued | (the cash side as above) | Fees Received in Advance |
| That demand reaches its accrual date | Fees Received in Advance | Income account |
| Overpayment with no demand to settle | (the cash side as above) | Advance Fees from Students |
| Advance applied to a demand | Advance Fees from Students | Fees Receivable |
| Refund approved | Income account, Caution Deposits, or Advance Fees (by refund kind) | Refunds Payable |
| Refund paid | Refunds Payable | Bank / Cash |
| Receipt cancelled | Reversing entry of the original | |
| Cash deposited in bank at day end | Bank | Cash |

### 5.2 Cash basis

Nothing is posted when a demand is raised, adjusted, or waived. Income is recorded when money arrives.

| Event | Debit | Credit |
|---|---|---|
| Cash or counter UPI received | Cash / Bank | Income accounts, per allocation |
| Cheque received | Cheques in Hand | Income accounts, per allocation |
| Cheque cleared | Bank | Cheques in Hand |
| Cheque bounced | Income accounts | Cheques in Hand |
| Online payment succeeds | Gateway Clearing | Income accounts, per allocation |
| Gateway settles to bank | Bank and Gateway Charges | Gateway Clearing |
| Money received for a refundable deposit | (the cash side) | Caution Deposits |
| Overpayment | (the cash side) | Advance Fees from Students |
| Advance applied to a demand | Advance Fees from Students | Income account |
| Refund paid | Income account, Caution Deposits, or Advance Fees | Bank / Cash |
| Receipt cancelled | Reversing entry | |

Under cash basis, outstanding fees are still fully tracked in the student ledger; they simply do not appear in the balance sheet.

### 5.3 Guarantees
- One event posts once: `journal_entries` is unique on (entity, source record, event key).
- An entry that does not balance cannot be committed (database trigger).
- Posted entries cannot be changed or deleted by the application; corrections are reversing entries.
- Nothing can be posted into a locked period; a late correction is dated in the current open period with a reference to the original.
- An entity whose accounting basis is not yet chosen cannot post, so fee collection cannot start for that entity until it is set. The basis cannot change once entries exist in an open financial year.

## 6. Worked example 1 – a normal quarter (accrual)

**Ananya Iyer, Class 6-B, academic year 2027-28.** One legal entity.

- Tuition ₹48,000 a year in four installments of ₹12,000, due 10 April, 10 July, 10 October, 10 January (priority 1).
- Transport ₹18,000 a year in four installments of ₹4,500, same due dates (priority 2).
- Sibling concession: 10% on tuition = ₹1,200 per installment.
- Late fee: ₹10 a day after the due date, capped at ₹500 per installment.

**Quarter 1 demands (accrual date 1 April, due 10 April)**

| Demand | Amount | Concession | Net |
|---|---|---|---|
| Tuition Q1 | 12,000.00 | 1,200.00 | 10,800.00 |
| Transport Q1 | 4,500.00 | — | 4,500.00 |
| **Total** | 16,500.00 | 1,200.00 | **15,300.00** |

**5 April – father pays ₹10,000 in cash.** Both demands have the same due date, so priority decides: tuition first.

| Demand | Before | Allocated | After |
|---|---|---|---|
| Tuition Q1 | 10,800.00 | 10,000.00 | 800.00 |
| Transport Q1 | 4,500.00 | 0.00 | 4,500.00 |

Receipt R/27-28/000123 for ₹10,000. Outstanding ₹5,300.

**30 April – mother pays the balance online by card.** The installment is 20 days overdue: 20 × ₹10 = ₹200 late fee, raised as a demand at payment time. She pays ₹5,500 (800 + 4,500 + 200). The school bears the gateway fee: 2% of 5,500 = ₹110.00, plus 18% GST on the fee = ₹19.80.

**2 May – the gateway settles ₹5,370.20 to the bank.**

**Journal**

| Date | Entry | Debit | Credit |
|---|---|---|---|
| 01/04 | Fees Receivable (Ananya) | 16,500.00 | |
| | Tuition Fees | | 12,000.00 |
| | Transport Fees | | 4,500.00 |
| 01/04 | Fee Concessions | 1,200.00 | |
| | Fees Receivable (Ananya) | | 1,200.00 |
| 05/04 | Cash in Hand | 10,000.00 | |
| | Fees Receivable (Ananya) | | 10,000.00 |
| 30/04 | Fees Receivable (Ananya) | 200.00 | |
| | Late Fees and Fines | | 200.00 |
| 30/04 | Payment Gateway Clearing | 5,500.00 | |
| | Fees Receivable (Ananya) | | 5,500.00 |
| 02/05 | Bank | 5,370.20 | |
| | Payment Gateway Charges | 129.80 | |
| | Payment Gateway Clearing | | 5,500.00 |

**Checks:** Fees Receivable for Ananya = 16,500 − 1,200 − 10,000 + 200 − 5,500 = **0.00**, matching the student ledger. Gateway Clearing = 5,500 − 5,500 = **0.00**. Total debits 38,900.00 = total credits 38,900.00.

**The same events on cash basis**

| Date | Entry | Debit | Credit |
|---|---|---|---|
| 05/04 | Cash in Hand | 10,000.00 | |
| | Tuition Fees | | 10,000.00 |
| 30/04 | Payment Gateway Clearing | 5,500.00 | |
| | Tuition Fees | | 800.00 |
| | Transport Fees | | 4,500.00 |
| | Late Fees and Fines | | 200.00 |
| 02/05 | Bank | 5,370.20 | |
| | Payment Gateway Charges | 129.80 | |
| | Payment Gateway Clearing | | 5,500.00 |

Tuition income is ₹10,800 on cash basis against ₹12,000 less ₹1,200 concession on accrual: the same net figure, shown differently.

## 7. Worked example 2 – mid-year admission, overpayment, and bounce

**Mohammed Farhan joins Class 8 on 16 August 2027.**

**Pro-rata.** Tuition ₹48,000 for 12 months (April to March) is ₹4,000 a month. He is charged from August: 8 months = ₹32,000.

| Installment | Covers | Normal | Charged |
|---|---|---|---|
| Q1 (April–June) | before joining | 12,000 | 0 |
| Q2 (July–September) | August, September | 12,000 | 8,000 |
| Q3 (October–December) | all | 12,000 | 12,000 |
| Q4 (January–March) | all | 12,000 | 12,000 |
| **Total** | | 48,000 | **32,000** |

Admission fee ₹15,000 and caution deposit ₹5,000 are one-time and charged in full.

**16 August – his father pays ₹30,000 by cheque** against dues of 8,000 + 15,000 + 5,000 = ₹28,000. ₹28,000 is allocated; ₹2,000 goes to the advance balance.

| Entry (accrual) | Debit | Credit |
|---|---|---|
| Fees Receivable (Farhan) | 28,000.00 | |
| Tuition Fees | | 8,000.00 |
| Admission Fees | | 15,000.00 |
| Caution Deposits | | 5,000.00 |
| Cheques in Hand | 30,000.00 | |
| Fees Receivable (Farhan) | | 28,000.00 |
| Advance Fees from Students | | 2,000.00 |

**20 August – the cheque bounces.** The allocations are reversed, the advance is removed, the receipt is marked cancelled (bounced), and a ₹500 bounce charge is raised.

| Entry | Debit | Credit |
|---|---|---|
| Fees Receivable (Farhan) | 28,000.00 | |
| Advance Fees from Students | 2,000.00 | |
| Cheques in Hand | | 30,000.00 |
| Fees Receivable (Farhan) | 500.00 | |
| Cheque Bounce Charges | | 500.00 |

He now owes ₹28,500, and the student ledger shows the same.

**10 October – Q3 falls due while he holds an advance.** Had the cheque cleared, the ₹2,000 advance would be applied automatically on the due date: Dr Advance Fees from Students 2,000 / Cr Fees Receivable 2,000, leaving ₹10,000 to pay for Q3.

## 8. Worked example 3 – withdrawal with deposit refund

**Priya Nair withdraws on 15 November 2027.** She has paid everything due so far, holds a ₹5,000 caution deposit, and has an unpaid library fine of ₹350 (raised by the Library module through the charge posting API).

- Future demands (Q4 tuition and transport) are cancelled with reversing adjustments. On accrual basis they had not reached their accrual date, so no income is reversed.
- The school's withdrawal policy in this example refunds no tuition for the current quarter.
- Deposit refund: 5,000 − 350 = **₹4,650**, approved by the Accountant (maker: Cashier; checker: Accountant).

| Entry | Debit | Credit |
|---|---|---|
| Caution Deposits | 5,000.00 | |
| Fees Receivable (Priya) – library fine settled | | 350.00 |
| Refunds Payable | | 4,650.00 |
| Refunds Payable | 4,650.00 | |
| Bank | | 4,650.00 |

Her ledger balance is zero and a Transfer Certificate can be issued. (TC issue is blocked while any demand is outstanding, unless an admin overrides with a reason.)

## 9. Controls and nightly checks

Every night at 04:00 IST, after the accruals and the advances, `Fees\Controls\FeeControls` (`fees:controls`, decision 119) runs for each school and each legal entity of it that has a basis and whose books have started. It works out again, from the fee records, what Fees should have posted, and compares it with the journal entries whose source is a Fees record (a demand, an adjustment, a payment, an advance entry, a cheque or a cash deposit) of that school. Reading only Fees' own entries means the entity's opening balances and vouchers made by hand do not count: the opening position is checked by the Accounting module later.

1. **Trial balance:** the Fees entries' debits equal their credits.
2. **Fees Receivable (accrual), per student:** dues put in the books, less what was paid on them ahead and put in the books then, less their live adjustments, less money put in the books on dues already accrued.
3. **Fees Received in Advance (accrual), per student:** money put in the books on dues not yet accrued.
4. **Advance Fees from Students, per student:** advance credits less debits put in the books.
5. **Caution Deposits:** deposit dues put in the books (accrual), or money put in the books on them (cash). Refunds join with M6.
6. **Cheques in Hand:** cheques and drafts put in the books, less those cleared since (decision 122). A bounced one is taken back with its payment.
7. **Cash in Hand:** cash payments put in the books, less cash deposits put in the books (decision 123). A cancelled receipt's payment is taken back with it.
8. **Money received:** what the payment entries debit equals the payments put in the books.
9. **Cached totals:** each due's `paid_amount` and `adjusted_amount` equal the sums of its allocations and live adjustments.
10. **Receipt numbers:** for every entity with receipts, whether its books have started or not, each financial year's series has as many receipts as numbers it handed out, so none is missing (decision 123). A number is taken inside the transaction that stores its receipt, so a rollback gives it back; the unique index refuses a number twice.

A difference is logged for the platform team and sent to the people who hold `accounting.books.manage` (message `fees.controls_failed`). Still to come: **Gateway Clearing** (with online payments, M5). The fee tests run the checks after every test of demands, charges, waivers, concessions and payments, and expect no difference.

## 10. Day-end closing

1. The cashier opens a session at the start of the day with an opening cash figure. A person has one open session at a time, for every entity (decision 120).
2. Every counter payment is tied to that session; the database refuses a payment into a closed one, and a close waits for a payment going in. A person who only takes fees sees the receipts and sessions of their own (scope "ses").
3. At close (**Collect fees → Close counter**), the system shows the cash the session should hold (the opening cash plus its cash payments whose receipts still stand) and what it took in the other modes. The cashier enters how many of each note and coin they counted (decision 123).
4. A count that differs needs a reason; the difference is sent to those who record the bank deposits (`fees.cash.deposit`, the Accountant). Nothing is posted for it: a shortage stays in Cash in Hand until the Accountant decides how to post it (Section 12, point 7).
5. On **Day-end closing**, the Accountant sees each entity's cash in hand (cash from closed sessions, and from payments outside a session, less what was deposited) and records each deposit: the bank account, the day, the amount (never more than is in hand), the bank's slip number and, if taken, a photo of the slip. It posts the cash-to-bank entry (Bank against Cash in Hand) when the entity's books have started. A deposit is the entity's, not one session's, as a school usually takes the whole day's cash to the bank together. It is never changed or deleted.
6. A closed session cannot be reopened. Correcting one in the next session with approval, an Accountant closing a session the cashier forgot, and reversing a wrong deposit are not built yet.

## 11. Payment gateway flow

```mermaid
sequenceDiagram
    actor P as Parent
    participant App as App or pay-link page
    participant A as API
    participant G as Gateway
    participant Q as Queue

    P->>App: Pay ₹5,500
    App->>A: Create payment (idempotency key)
    A->>A: Lock demands, create pending payment and gateway order
    A->>G: Create order
    A-->>App: Order details
    App->>G: Parent pays in the gateway's checkout
    G-->>App: Result (not trusted)
    G->>A: Webhook: payment captured (signed)
    A->>A: Verify signature, store event, ignore if already seen
    A->>Q: Process on the critical queue
    Q->>A: Mark success, allocate, post journal, issue receipt (one transaction)
    Q->>P: Receipt through the messaging pipeline (WhatsApp or SMS)
    Note over A,G: A job re-checks any payment still pending after 15 minutes,<br/>and a nightly job compares the day's orders with the gateway
    G->>A: Settlement report (next working day)
    A->>A: Match items, post settlement entry, flag mismatches
```

- The browser's "success" message is never trusted; only the signed webhook or a direct status check marks a payment successful.
- If the money was taken but the webhook never arrived, the re-check job finds it.
- If demands were settled another way in the meantime (for example at the counter), the online payment goes to the advance balance and the Accountant is alerted so a refund can be offered.

## 12. Open points for the accountant

1. Accrual or cash basis for each pilot school's entities (deferred by the product owner).
2. Whether income should accrue on the first day of the period (as designed) or on the due date.
3. Whether concessions are shown as a deduction from income or as an expense.
4. Treatment of RTE students: whether a receivable from the state is raised at the notified per-child amount.
5. Whether GST on gateway charges is ever claimable for the entity.
6. Fund accounting needs (earmarked funds, corpus) for the first customers.
7. How a cash difference at day end is posted: a shortage recovered from the cashier, or written off to a "Cash short and excess" expense, and an excess held as a liability or taken to income (decision 123 records the difference and its reason, and posts nothing).
