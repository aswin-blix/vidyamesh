# Progress

_Last updated: 09/12/2026_

## Current phase
**Phase 4a – Fee Collection.** M1 (accounting core) is built in two parts (decision 110): **A** (the books, built) and **B** (the posting rules for accrual and cash, built as document 10 writes them, decision 115; the chartered accountant's review comes later). M2 (fee setup) is built in four parts (decision 111): **A** (fee groups and heads, built), **B** (structures and installments, built, decision 112), **C** (each student's fees, built, decision 113), **D** (concessions and late fee rules, built, decision 114). M2 is complete. M3 (the student ledger) is built in four parts (decision 116): **A** (each student's demands, concessions as adjustments, accrual into the books, built), **B** (the charge posting API, late fees, waivers and write-offs, built, decision 117), **C** (payments, allocation, advance balance, deposits, built, decision 118), **D** (opening balances importer, arrears, nightly controls, built, decision 119). M3 is complete. M4 (counter collection) is built in four parts (decision 120): **A** (the counter and receipts, built), **B** (cancelling and sending receipts, built, decision 121), **C** (cheques, built, decision 122), **D** (day-end closing and the cash and receipt-series controls). **Phase 2 – School Setup & People** is built (M1 to M5) and waits for review, as does Phase 1b (decision 85).

### Where to pick up (08/12/2026)
- Eight branches, each taken from the one before. Review and merge them to `main` in this order:
  1. `feat/module-switches` (Phase 1b M5)
  2. `feat/academic-years` (M4 part C)
  3. `feat/setup-wizard` (M4 part D)
  4. `feat/import-export` (M4 part F)
  5. `feat/academic-structure` (Phase 2 M1, built: parts A to E)
  6. `feat/students` (Phase 2 M2, parts A to E3, Phase 2 M3, parts A to D, Phase 2 M4, parts A and B, and Phase 2 M5, parts A to D; also the one-step presets of decision 91 and the CBSE plan of decision 93)
  7. `feat/accounting` (Phase 4a M1 part A, the Books module)
  8. `feat/fees` (Phase 4a M2 parts A to D: fee groups and heads, fee structures, each student's fees, concessions and late fee rules; Phase 4a M1 part B, the posting rules; and Phase 4a M3 parts A to D, demands, charges, late fees, waivers and write-offs, payments and advances, opening balances, arrears and the nightly controls; and Phase 4a M4 parts A to C, the counter, receipts, their cancellation and sending, and the cheque register)
  A change asked for in a review is made on its branch and carried forward into the later ones.
- **Phase 1b exit criteria**, checked 06/12/2026:
  - **Sign-up to a configured, branded workspace:** sign-up, approval, profile, branding, legal entities, academic year and the setup wizard each have a browser journey. No single demo script runs them end to end. The product owner walks it at review.
  - **An impersonation session appears in the audit log:** covered by tests (decision 76).
  - **A templated PDF with Hindi text prints correctly:** covered by tests against the real Gotenberg (M2).
- **Phase 2 exit criteria** are met (decision 109's entry below).
- **Running it locally:** [docs/LOCAL_SETUP.md](LOCAL_SETUP.md). A development database seeded earlier needs `php artisan migrate`, `php artisan access:sync` and `php artisan db:seed` to get the trust's books and Chennai's fee heads, structures, students' fees, concessions and late fee rule, then `php artisan fees:plans` to raise the students' dues. Part B also needs `php artisan migrate`, `php artisan access:sync` and `php artisan db:seed` (the ID card charge head and charge); part C `php artisan migrate` and `php artisan db:seed` (the demo payments); part D `php artisan migrate` and `php artisan access:sync` (the opening balances table and the Accountant's import permissions); M4 part A `php artisan migrate`, `php artisan access:sync` and `php artisan db:seed` (the counter tables, the new permissions, Selvi Rajan the cashier, and a receipt for every demo payment); M4 part B `php artisan migrate` and `php artisan access:sync` (receipt cancellations and the cancel permission); M4 part C `php artisan migrate`, `php artisan access:sync` and `php artisan db:seed` (the cheque register, with the cheques already taken entered as in hand; the cheque permissions; the Cheque Bounce Charge head, the ₹500 bounce charge, and older demo cheques deposited and cleared).
- **Nothing is pushed.** All work is committed locally on the eight branches above.
- **Next:**
  1. **For the product owner:** a chartered accountant reviews document 10, Sections 5 to 8 (posting rules and worked examples) and Section 12 (open points), and the accounting basis of each pilot school's entities. The rules are built as written (decision 115); what the accountant changes is made in a new decision before go-live.
  2. The product owner reviews Phase 1b, Phase 2, Phase 4a M1, M2, M3 and M4 parts A to C, and changes asked for are made on their branches.
  3. **For the product owner:** who may give the Cashier role. The School Admin and Principal do not hold `fees.payment.collect`, so under decision 46 neither can (decision 120). Either the Principal's template gains it, or a Group Admin gives the role.
  4. Phase 4a M4 part D (day-end closing: expected and counted cash by denomination, the difference explained, the bank deposit posting cash to bank; and the cash and receipt-series controls) starts once the product owner says so.
  5. For the product owner: two pilot schools' real fee structures and receipts (document 18, Phase 4a needs), to check structures and students' fees against them. Two questions for them: do they charge a structure to chosen students by hand (not built), and what does a student who leaves mid-term owe for the rest of the term (today: what accrued before they left).
  6. For the product owner: a Tamil Nadu admission register and TC sample (document 19, item 23), to fit the default layouts to the state form.

### Phase 4a M4 part C – the cheque register (decision 122)
- **At the counter:** a cheque or demand draft asks for the bank it is drawn on and the date on it. A post-dated cheque is accepted up to 90 days ahead. A stale one, dated more than three months back, is refused. The receipt prints the bank and date and "subject to realisation".
- **Fees → Cheques:** cheques in hand and in the bank, with post-dated ones marked; cleared, bounced and returned ones between two days. The Accountant (`fees.cheque.manage`) ticks cheques in hand and deposits them into one of the entity's bank accounts, then records each as **Cleared** or **Bounced** as the bank statement shows. A Cashier sees the cheques of their own sessions.
- **Into the books:** a cleared cheque moves its amount from Cheques in Hand to the bank account. A bounced one is taken back like a cancelled receipt: the dues are open again, the advance it left is taken back, its entries are reversed on the bounce day, and the receipt is cancelled.
- **Bounce charge:** set under **Fee heads → Cheque bounce charge** (a fine or charge head and an amount). The usual fee heads now include **Cheque Bounce Charge** (account 4310). The Accountant can change the charge or charge nothing for one cheque. The family is told by message with the amount now due.
- **Refused:** depositing a cheque before its date, or while a cancellation of its receipt waits; cancelling a receipt whose cheque is in the bank (wait for the bank) or has cleared (a refund, M6); and a bounce when the advance the payment left has been used or a due it paid early has accrued since (the Accountant corrects it by hand). The database keeps each cheque's steps in order and refuses a cheque payment with no register row.
- **Demo:** the trust charges ₹500 for a bounce. Cheques received more than a week ago are deposited into the State Bank account and cleared, and newer ones are in hand. The new browser journey has Karthik take a cheque for Class 2 B's first student, deposit it and record it as bounced with the charge.
- **Checks (09/12/2026):** `composer lint` and `composer analyse` clean; 600 backend tests: the full run passed 598 and failed two, the Principal's permission list (now with `fees.cheque.view`) and the demo's fee heads (now with Cheque Bounce Charge); both expectations were updated and their files pass again (18 tests); `npm run lint`, `npm run i18n:check` (3,328 keys) clean; build and size 247.5 KB of 250 KB; 66 browser journeys pass.

### Phase 4a M4 part B – cancelling and sending receipts (decision 121)
- **Cancelling:** on **Fee receipts**, **Cancel** asks with a reason (`fees.receipt.cancel`: the Cashier for their own sessions' receipts, the Accountant for any); another Accountant approves in **My approvals** (the Principal when nobody else holds the role). Approved, the money is taken back without changing anything already written: allocations reversed by new rows of the opposite amount, the dues open again, the advance it left taken back, its journal entries reversed on the day, the receipt and its document cancelled with the reason. The number is not used again. The student's page shows the payment struck through with the day it was cancelled; the counter session no longer counts it.
- **Refused** when the advance the payment left has been used since, or when it paid a due early and that due has since fallen into the books; the Accountant corrects those by hand.
- **Sending:** after every counter payment, the guardian who paid (or else those who pay the student's fees) gets a message by email, SMS or WhatsApp as each can be reached, with the amount, receipt number and the link to check it. **Send again** on the receipts list. Guardians are now message recipients (type `guardian`). SMS and WhatsApp still need the school's provider templates and credit; until then only email goes.
- **Controls:** a cancelled payment and its reversal net to nothing, and the nightly check agrees.
- **Checks (08/12/2026):** `composer lint` and `composer analyse` clean; 593 backend tests: the full run passed 592 and failed one, a template preview in `DocumentsTest` whose PDF request to Gotenberg failed under load; that file passes alone (10 tests) and nothing in part B touches it; `npm run lint`, `npm run i18n:check` (3,260 keys) clean; build and size 244.6 KB of 250 KB; 65 browser journeys pass.

### Phase 4a M4 part A – the fee counter and receipts (decision 120)
- **Collect fees** (Accountant, Cashier: `fees.payment.collect`): open a counter session with the cash in the drawer (one open session a person), find a student by name or admission number, see the family's dues for each entity (brothers and sisters paid for by the same guardian, every year's dues still to be paid, what is due now, each child's advance), and take the payment by any mode. The receipt is issued in the same transaction; the form's key makes a double click or a retry give the same receipt. The Accountant can choose which dues it settles (`fees.allocation.override`).
- **Receipts:** one a payment, a family's too, numbered `R/26-27/00001` for each entity, reset each April; an A5 PDF in English, Tamil or Hindi with the amount in words and a verification QR, drawn from the document engine's snapshot when opened. **Fee receipts** lists those between two days: all of them with `fees.receipt.view` (Accountant, Principal, Auditor), one's own sessions' otherwise. The student's fees page shows each payment's receipt number.
- **Database:** a receipt changes only its status, once, and is never deleted; a payment cannot go into a closed session.
- **Demo:** Selvi Rajan (`selvi@srividya.example`) is the cashier; every demo payment has its receipt. The new browser journey takes ₹500 from Class 10 A's first student and opens the receipt.
- **Checks (08/12/2026):** `composer lint` and `composer analyse` clean; 586 backend tests: the full run passed 585 and failed one, the Principal's permission list, which now includes `fees.receipt.view`; its expectation was updated and its file passes again; `npm run lint`, `npm run i18n:check` (3,243 keys) clean; build and size 243.8 KB of 250 KB; 65 browser journeys pass.
- **Planned later:** four features from a school services proposal that the spec lacks (recorded classes, an AI doubt assistant, online quizzes, a digital yearbook) are listed in the plan under **Candidates, not yet planned** and in document 19, items 37 to 40.

### Phase 4a M3 part D – opening balances, arrears and the nightly controls (decision 119)
- **Opening fee balances:** **Import data → Opening fee balances** (Accountant: `fees.opening.import` with `imports.batch.run`) reads admission number, fee head, what it was for, amount owed and due date. Each row is kept (`fee_opening_balances`, never changed) and becomes a due of the student's current year (`source = opening`), raised through the demands service the charge posting API uses, with no entry in the books: it must fall due before the books of the head's entity start, which hold it as an opening balance. Refused: a later due date, an entity with no basis or start, the same row twice or already imported. Flagged: a head the structures already charge up to that day. Taking the import back cancels the dues until one is paid on, reduced or has a waiver asked.
- **Arrears:** not copied into the new year (changed from document 09). An earlier year's unpaid due stays in its year; a later year's student page lists it under **Arrears**, the section list has an **Arrears** column, and payments settle it with that year's dues in the school's order.
- **Nightly controls** (`fees:controls`, 04:00 IST): for each entity with a basis whose books have started, what Fees should have posted is worked out from the fee records and compared with the journal entries Fees made for the school: the entries balance; Fees Receivable, Fees Received in Advance and Advance Fees per student; Caution Deposits; Cheques in Hand; money received; each due's paid and taken-off amounts. A difference is logged and sent (in-app and email, `fees.controls_failed`) to whoever holds `accounting.books.manage`. Cash, gateway and receipt-series checks come with M4 and M5. The fee tests run the controls after every demand, charge, waiver, concession and payment test and expect no difference.
- **Demo:** no opening balances or earlier-year dues are seeded; the new browser journey imports one for Class 3 B's first student and takes it back.
- **Checks (08/12/2026):** `composer lint` and `composer analyse` clean; 578 backend tests pass (9,720 assertions; run with `vendor/bin/pest`, since `composer test` hit Composer's 900-second limit on a cold start); `npm run lint`, `npm run i18n:check` (3,174 keys) clean; build and size 241.3 KB of 250 KB; 64 browser journeys pass.

### Phase 4a M3 part C – payments, the advance balance and deposits (decision 118)
- **What:** the ledger that the fee counter (M4) and online payments (M5) will write to. A payment is for one legal entity, from one student or a family; it settles the dues that have fallen due by the day it was received, oldest due date first (or, as the school chooses under **Fee heads → How payments settle dues**, by the fee head's order of payment first), or the dues the person taking it chose; what is left over is the student's **advance**, used automatically when the next due falls due (a nightly run at 03:15, and before every payment). A family payment needs the guardian who pays and settles the children's dues as one list.
- **Safe against double entry:** each payment carries a key; sending it again (a double click, a retried webhook) answers the payment already recorded. The students' rows are held while a payment is recorded, so two cashiers cannot settle the same due.
- **Into the books:** one entry a child, as document 10 writes them: cash, bank or cheques in hand against Fees Receivable, Fees Received in Advance for a due paid before it accrues (released when it does), and Advance Fees from Students for what is left over. Money received before the entity's books start is in the opening balances and posts nothing.
- **Deposits:** a caution deposit is paid like any due; the student's page shows the deposits held. Refunds are M6.
- **On screen:** a student's fees page has a **Payments** card (each payment, how it was paid, what it settled, what it kept as advance; the advance balance and how it moved; deposits held), and a due's **History** shows how it was paid. No screen takes a payment yet, at your choice: that is the counter (M4), with receipts.
- **Moved to part D:** the nightly controls of document 10, Section 9. Until the opening balances are in the books, a school whose books start after its first fees (the demo trust's) would fail every check. Built in part D by reading only the entries Fees made, which leaves the opening position to the Accounting module (decision 119).
- **Unchanged, as document 10 says:** a due with money on it is never recalculated when the plans change; what is owed back is a refund (M6).
- **Demo data:** six students in ten have paid everything fallen due, two only the first term, one half of it and one nothing; brothers and sisters together; one in twenty-five ₹1,000 more, kept as advance. None is in the books (they start in April 2027). A full `php artisan migrate:fresh --seed` took 31 seconds here.
- **Tests:** Pest: 573 passed (9,535 assertions); 5 new in `tests/Feature/Fees/PaymentsTest.php` (dues settled in order with the rest kept as advance and applied when the next due falls due; the school's order, dues chosen and money held for a due not yet accrued until it accrues; a family payment, one entry a child; one payment per key and the refusals; the database's refusals), and the demo test checks the payments. Larastan, Pint and ESLint are clean. Translations: 3,170 keys. Initial JavaScript: 240.8 KB gzip. Playwright: 63 passed, with a new journey (`payments`: a student's payments and advance, and the order setting). The first full run failed the year-end late fee journey: its student now had a demo payment, so it uses P. Harish, who paid nothing; then all passed. The first Pest run stopped on a helper name already used by the Books tests, renamed.
- **Development database:** `php artisan migrate`, then `php artisan db:seed`.

### Phase 4a M3 part B – charges, late fees, waivers and write-offs (decision 117)
- **The charge posting API:** other modules (transport, library, hostel) charge a student through Fees' `Charges` contract: a due on a charge or fine head, owed in the year of the day charged, in the books that day, once for the module's own record, cancelled only while unpaid. Where Fees is off it refuses.
- **Charges by hand:** on a student's fees page, **Add a charge** (the Accountant): a head, a label, the amount, a due date not before today and a reason. A charge by hand can be cancelled with a reason while unpaid.
- **Late fees:** **Charge late fees now** on Late fee rules charges each overdue due from the structures (not deposits) with something left to pay its late fee by the year's rule, as a due of its own on the rule's fine head, owed today. Running it again later replaces a grown fee that nothing is paid on. The dues card shows the late fee an overdue due would be charged until it is. It is not run nightly; the school chooses when. Charging on full payment comes with payments (part C).
- **Waivers and write-offs:** from a due's **Actions** menu. A waiver (fines and charges only) of ₹500 or less is approved at once; above it, another Accountant approves. A write-off (any due) always waits for the Principal and posts to Bad Debts Written Off. Only the approval takes the amount off; an approval is refused if payments or concessions have since left less than was asked. Neither can be done in a support session.
- **Changed from document 08:** the Cashier does not ask for waivers yet. Giving the Cashier role a permission the School Admin lacks meant the School Admin could no longer give anyone the Cashier role (the audit journey caught it). It comes with the counter (M4), with a decision on who may give the Cashier role.
- **Fixed on the way:** a concession given after a write-off could take a due below nothing; concessions are now capped at what is left. And "today" for fees was midnight in India compared with dates at midnight UTC, so a charge made today counted as later and was not put in the books; it is now the date in India.
- **Known gap:** the installments card still shows a concession as worked out even where a write-off has left no room for it; the dues card shows what is owed.
- **Demo data:** an "ID Card and Diary" charge head (Other Income, 4190) and a ₹150 replacement ID card charged to the first Class 5 student. The demo has one Accountant, so a waiver above ₹500 has nobody to approve it there.
- **Tests:** Pest: 568 passed (9,307 assertions); 5 new in `tests/Feature/Fees/ChargesAndWaiversTest.php` (the charge API once per source, replaced and cancelled, and in the books; charges by hand; late fees charged and grown; waivers and write-offs through approval with the concession cap; the database's refusals), and the demo test. Larastan, Pint and ESLint are clean. Translations: 3,140 keys. Initial JavaScript: 239.4 KB gzip. Playwright: 61 passed, with two new journeys (`charges-and-waivers`, `year-late-fees`); the first full run failed the audit journey (the Cashier change above) and the student fees journey (History moved into the Actions menu), both fixed, then all passed.
- **Development database:** `php artisan migrate`, `php artisan access:sync`, `php artisan db:seed`.

### Phase 4a M3 part A – each student's dues (decision 116)
- **What:** a demand for every installment a student is charged, raised from their fee plans with the same calculator the screens use; each approved concession's share taken off as an adjustment; and each demand put in the books (Dr Fees Receivable, Cr the fee head's income; concessions Dr Fee Concessions) when its period starts, or on the day it was raised when that is later.
- **Changes follow, never edits:** while nothing is paid on a demand, a change to the student's plans, optional fees or concessions cancels it (with a reason) or reverses an adjustment and adds the right one, and what was in the books is reversed the same day. A demand with money on it is left alone; payments come in part C.
- **When nothing is posted:** cash basis; a demand that accrues before the entity's books start (it belongs in the opening balances); and a demand whose day cannot be posted yet (no basis chosen, no open month), which a nightly run at 03:00 retries. Entries the nightly run posts have no person (`posted_by` may now be empty).
- **On screen:** a student's fees page has a **Dues** card: amount, taken off, paid, still to pay, overdue, status, whether each is in the books, cancelled dues on request, and each due's history. The section list has a **Still to pay** column. The installments card stays as the working-out behind the dues.
- **Module rule changed:** any module may use a core module's `Contracts` and `Events` without naming it (the registry refuses a core module in `requires`); Fees posts through Books' contract this way. CLAUDE.md, documents 05 and 06 say so.
- **Demo data:** Chennai's students have their dues, with concessions taken off. The trust's books start in April 2027, so this year's dues are marked as in the opening balances, with no entry. Seeding takes about 13 seconds longer than before: each demo Activity Fee choice raises that student's dues.
- **Not built:** the nightly controls of document 10, Section 9 (with part C, when there are payments to check); the charge posting API, late fees, waivers and write-offs came with part B.
- **Tests:** Pest: 563 passed (9,026 assertions); 5 new in `tests/Feature/Fees/DemandsTest.php` (raising and accruing on the day, concessions with reversals when one changes or ends, cancelling with the books reversed and keeping a paid demand, cash basis and waiting for the books, the database's refusals) and 1 in the demo test. Larastan, Pint and ESLint are clean. Translations: 3,094 keys. Initial JavaScript: 237.2 KB gzip. Playwright: 59 passed on the first run. The student fees and concessions journeys now check the dues.
- **Development database:** `php artisan migrate`, then `php artisan fees:plans` to raise the dues.

### Phase 4a M1 part B – the posting rules (decision 115)
- **What:** what each money event debits and credits, on accrual and on cash basis, as document 10, Section 5 writes them: demands accruing (with money paid ahead), concessions, waivers and write-offs, payments by cash, bank, cheque or gateway (with overpayment to the advance), advances applied, cheques cleared and bounced, cash deposited, gateway settlements with their charges, refunds approved and paid, receipts cancelled.
- **Built ahead of the accountant's review**, at the product owner's choice: nothing real is posted yet, and changes from the review come in a new decision before go-live.
- **How modules use it:** Fees (from M3) and later modules call Books' `Postings` contract inside their own transaction, naming only the fee head's account; the rules choose the rest. Document 05 and 11 had Fees raise events that Books listened to; a core module cannot use an optional one's events, and a listener cannot refuse cleanly, so it is a contract (decision 115).
- **Nothing on screen** yet: the first postings come with the student ledger (M3).
- **Fixed:** a reversing entry dropped the student from its lines, so a bounced cheque did not restore the student's receivable (part A's journal).
- **Tests:** Pest: 557 passed (8,849 assertions); 5 new in `tests/Feature/Books/PostingRulesTest.php`: document 10's worked examples 1 to 3 on both bases (every entry, each balance that must come to zero, the trial balance), money paid ahead, a cash deposit and a write-off, and posting once, reversing once and the refusals. The first run of the new tests failed twice: once on the reversal bug above, once on my own test, which paid a deposit on accrual basis without raising it first. Larastan, Pint and ESLint are clean. Translations: 3,067 keys. Initial JavaScript: 235.9 KB gzip. Playwright: 59 passed on the first run.
- **Development database:** nothing to run.

### Phase 4a M2 part D – concessions and late fee rules (decision 114)
- **Where:** Fees → **Concessions** (the year's concessions and where each stands; **Kinds of concession**, kept by the Accountant) and Fees → **Late fee rules**. A concession is given on the student's page under **Students' fees** (**Give a concession**, **End**), which now shows each installment's concession and what is left to pay.
- **Who:** the Accountant and School Admin give and end concessions; the Accountant, Cashier, Principal, Vice Principal, School Admin and Auditor see them. Kinds and late fee rules are kept by the Accountant and seen by the fee setup roles.
- **Approval:** worth less than ₹5,000 off the student's year, a concession is approved at once and recorded; from ₹5,000 it waits for the Principal under My approvals, with what it takes off the year. Document 08 also named "25% of a head"; the threshold is now by amount only, as the engine's are, and each school can change the step.
- **How it is taken off:** on each installment it covers (by the installment's start date), fixed amounts first, then percentages of what is left, rounded to the rupee, never below zero. A fixed amount is off each installment. One that would take nothing off is refused.
- **Ending:** an approved concession is ended after a last day with a reason; later installments are charged in full. A rejected, withdrawn or ended concession stays on record.
- **Late fee rules:** a year's rules, one per fee head: one amount, an amount a day after the grace days, or slabs by days late; an optional cap; charged as a fine head (Late Fee). The screen shows what each would charge 8 to 90 days late.
- **The database refuses** a concession not asked as waiting, any change to what was asked, deciding or ending it twice, ending one not approved, a deposit, fine or charge head, a percentage above 100, and deleting concessions, kinds or rules.
- **Not built:** adjustments against demands, charging and waiving late fees (they need demands, M3); concessions given automatically by a rule (for every younger sibling); no pilot has asked.
- **Demo data:** the usual four kinds; four younger brothers and sisters with 10% off Tuition Fee (approved at once), a staff ward's half Tuition Fee and a need-based ₹2,000 a term (approved by Meenakshi), nothing left waiting; Class 8 has none. 2026-27 has "Late payment": ₹10 a day after 7 grace days, at most ₹500, on every head.
- **Tests:** Pest: 552 passed (8,791 assertions). 7 new: `tests/Feature/Fees/ConcessionsTest.php` (6: approval at once below ₹5,000 and by the Principal above it, with what it takes off the year; fixed before percentage, never below zero, rejected and withdrawn ones; ending, what is asked, kinds, and the database's refusals; the cashier and module_off; the late fee calculator; one late fee rule a head a year, fine heads, examples) and the demo data (1). The first full run gave 4 failures: three role permission lists that now include the concession permissions, and the architecture test, which caught `orderByRaw` in the two new controllers (now sorted in PHP, as fee heads are). The first Pest runs also found two bugs, both fixed: adding the usual kinds answered with the list from before they were added, and a withdrawn approval request was recorded as rejected (the engine calls the handler's `rejected()` for withdrawn and expired requests too, so the handler now reads the request's status; the listener written for it was removed). Larastan, Pint and ESLint are clean. Translations: 3,067 keys in en, ta and hi. Initial JavaScript: 235.9 KB gzip. Playwright: 59 passed (2 new: `concessions.spec.js`, Karthik gives Class 8 B's second student a sibling concession, approved at once, ends it, and Meenakshi rejects a staff ward concession; `late-fee-rules.spec.js`, the demo rule's examples, an overlapping rule refused, a slab rule for 2027-28). The first full run failed 4: my two new journeys and `student-fees.spec.js` read the wrong footer cell (the new Concession and To pay columns) and a field label; `staff-sign-in.spec.js` once opened another teacher (it reads the first row before the Designation filter reloads the list; not touched by this part). The second full run passed all 59.
- **Development database:** `php artisan migrate` and `php artisan access:sync`; `php artisan db:seed` adds the demo concessions and rule.

### Phase 4a M2 part C – each student's fees (decision 113)
- **Where:** Fees → **Students' fees** (Accountant, Cashier, Principal, Vice Principal, School Admin, Auditor see it; the Accountant chooses optional fees). Choose a section: each student, the structures that apply and their total for the year. Open a student: the structures and from when, each installment with what is charged and why, and the optional fees.
- **Automatic:** a student is under every approved structure of the year that applies to them. Plans follow at once when a structure is approved, archived or brought back, and when a student is admitted, moves section or stream, leaves, comes back, is cancelled or their RTE admission changes; a nightly run catches up anything missed (for example while Fees was off).
- **Forward only:** a change ends the old structure the day before and starts the new one that day; installments that started earlier stay with the old one. A student who leaves is charged what started before they left. An admission moved on its first day is charged nothing under the first structure.
- **Pro-rata:** a part-year fee is charged from the month the student joins, by month, rounded to the rupee (document 10's worked example: tuition ₹12,000 a quarter, joining 16 August, pays ₹8,000 for Q2).
- **New students** are those with no earlier year here and admitted no earlier than six months before the year, so students imported at go-live are not charged admission fees.
- **Optional fees:** taken from a day and left after a day; charged for installments that start while taken.
- **The database refuses** a plan for a structure not approved or of another year, any change to a plan except ending it once, deletions, and an option on a head that is not optional. A fee head in use keeps its optional and part-year settings.
- **Not built:** demands and dues (M3: the screen shows what will be charged), structures given to chosen students by hand, and what a leaving student owes for the rest of a term.
- **Demo data:** approving the structures gave every Chennai student their plans (RTE admissions are under none); LKG to Class 7 take the Activity Fee; Class 8's choices are left to make by hand.
- **Tests:** Pest: 545 passed (8,454 assertions). The first full run gave 4 failures, all expected from the change: three role permission lists that now include `fees.plan.view`, and the module rules test, which now lets Fees read Students' enums as well as its models (decision 113). 6 new tests: `tests/Feature/Fees/StudentFeesTest.php` (5: pro-rata as in document 10's worked example, a student admitted after approval, an imported continuing student; section change, leaving, a revision and an RTE change moving fees forward; an admission corrected on its first day; optional fees, validation, permissions and module_off; the database's refusals and the nightly catch-up) and the demo data (1). The fee test helpers moved to `tests/Feature/Fees/FeesHelpers.php`. Larastan and Pint are clean. ESLint is clean. Translations: 2,945 keys in en, ta and hi. Initial JavaScript: 231.4 KB gzip. Playwright: 57 passed (1 new, `student-fees.spec.js`: Karthik opens a Class 8 B student, has them take the Activity Fee, then from July so it is not charged). Two earlier journeys clicked the menu link "Students", which now also matches "Students' fees"; they use an exact label. One full run had the books journey miss its toast within 5 seconds (the request was made) and three later journeys fail because of the request it left waiting; the next full run passed all 57.
- **Development database:** `php artisan migrate` and `php artisan access:sync`; `php artisan db:seed` adds the choices.

### Phase 4a M2 part B – fee structures and installments (decision 112)
- **Where:** Fees → **Fee structures** (same people as fee heads; the Accountant changes them; the Principal approves).
- **A structure** is for one academic year and some students: classes, and if needed streams, mediums, new or continuing students, and RTE students or the others. It lists each fee head's installments: what period each covers, when it is due, how much.
- **Adding a fee head** takes its amount for the year and how it is paid: once, by term, by quarter or by month, due on a chosen day of the month. The amount is split to the rupee, the remainder in the last installment. Each installment can then be changed (inside the year, not overlapping, due no later than its period ends).
- **Approval:** the Accountant asks; the Principal approves in **My approvals**. Nothing changes while it waits. Once approved it is final, and the database refuses any change. A change is a **revision**, which replaces the old structure when approved. Two approved structures that could reach the same student never charge the same fee head.
- **Copy to a year:** a draft copy with every date moved to the other year.
- **Not built:** the state's approved fee per class and its warning (SPEC 5.2), left for the compliance work. Students get structures in part C.
- **Also fixed:** the rupee field added typed digits to the old amount when tabbed into; it now replaces it.
- **Demo data:** Chennai's 2026-27 has six structures: new admissions (admission fee and caution deposit), LKG–UKG, 1–5, 6–8, 9–10 (approved by Meenakshi) and 11–12 (a draft).
- **Tests:** Pest: 539 passed. The first full run had one failure: the module rules refused Fees reading School Setup's list of mediums; structures now check mediums against the school's sections, and the run is clean. 7 new tests in `tests/Feature/Fees/FeeStructuresTest.php`; the demo data test checks the structures. Larastan and Pint are clean. ESLint is clean. Translations: 2,892 keys in en, ta and hi. Initial JavaScript: 229.1 KB gzip. Playwright: 56 passed (1 new, `fee-structures.spec.js`: Karthik copies Classes 9 and 10 into 2027-28, raises Term I's tuition and adds the activity fee, asks for approval; Meenakshi approves).
- **Development database:** `php artisan migrate`; `php artisan db:seed` adds the structures.

### Phase 4a M2 part A – fee groups and fee heads (decision 111)
- **Where:** the optional module **Fees**, off until a school switches it on in **Modules** (the sample Standard and Premium plans include it). Menu: **Fee heads** (Accountant, Cashier, Admission Counselor, Principal, Vice Principal, School Admin, Auditor see it; the Accountant changes it).
- **Fee heads:** each says what is charged, its kind (recurring, one-time, refundable deposit, fine, charge), the legal entity it is collected for, the entity's bank account it is paid into, and the account of the entity's books it goes to (income, or a liability account for a deposit). Also a name in the regional language for receipts, a short code, a GST rate (stored now, applied with demands and receipts), optional, charged for part of the year, and the order in which a part payment settles fees due the same day. A head needs its entity's books to be set up.
- **Groups:** show heads together on structures and receipts. Archived, never deleted, and not while they hold heads.
- **The usual fee heads:** nine heads most schools use, each in its usual group and account, added in one step for an entity and bank account.
- **The database refuses** another entity's bank account or books account, an account of the wrong kind, part-year charging on a head that is not recurring, an unknown GST rate, and duplicate names or codes; nothing is deleted.
- **Changed from document 04:** `account_id` in place of `income_account_id` and `is_refundable_deposit`, `archived_at` in place of `is_active`, and the new `fee_groups` table.
- **Demo data:** Fees is on at Chennai with the nine usual heads for the trust into its SBI account; Madurai has it off.
- **Tests:** Pest: 532 passed (7,895 assertions). The first full run gave 7 failures, all lists that now include Fees or `fees.setup.view` (role permission lists, plan features, the modules list); after updating them the run is clean. 6 new tests: `tests/Feature/Fees/FeeHeadsTest.php` (4) and the demo data (2: Chennai's heads, and sample plans seeded earlier taking Fees on). Larastan and Pint are clean. ESLint is clean. Translations: 2,793 keys in en, ta and hi. Initial JavaScript: 224.8 KB gzip. Playwright: 55 passed (1 new, `fees.spec.js`: Karthik adds a group and a head, is told the name is taken, changes, archives and brings it back).
- **Development database:** `php artisan migrate` and `php artisan access:sync`; `php artisan db:seed` switches Fees on at Chennai with the usual heads.

### Phase 4a M1 part A – the books (decision 110)
- **Where:** a new core module, **Books**, always on, so a school that only collects fees still has complete books from the first receipt; the optional Accounting module (vouchers, statements, reconciliation, closing) comes later. Menu: **Books of account** (Accountant, Principal, Auditor).
- **Setting up an entity's books:** the chart of accounts from the template in document 10 (assets, liabilities, funds, income, expenses), an account for each bank account, the accounts the posting rules will use, and the financial year (April to March) holding the day the books start, with its twelve months. Bank accounts added later are put in the chart with one click. The next year is added when it is near.
- **Chart of accounts:** in code order with groups indented, what each account is used for, and contra accounts marked. The Accountant adds accounts and groups, renames, renumbers, moves an account within its kind, and makes accounts inactive, except one a posting rule uses.
- **Locking a month:** the Accountant asks, with a reason, once the month has ended and the earlier months are locked; the Principal approves in **My approvals**; a locked month never opens again.
- **The journal:** nothing is posted yet (part B). The service that will post is built and tested, and the database refuses an entry that does not balance, a change or deletion of a posted entry or line, a line added later, an entry in a locked month or outside its year, and posting before the accounting basis is chosen. On Legal entities, the basis and the books' start date can no longer change once entries exist.
- **Also fixed:** a switched-off module's route behind a permission answered "forbidden" instead of "switched off" (it was still closed); the order is fixed and tested.
- **Demo data:** the trust's books are set up (2027-28, the year they start, with its two bank accounts). The transport company's are left for setting up by hand.
- **Tests:** Pest: the full run gave 524 passed and 2 failed (two lists of the Chairman's permissions, which now include `accounting.books.view`); after updating them, the Access tests ran again, 35 passed. 10 new tests in `tests/Feature/Books`. Larastan and Pint are clean. ESLint is clean. Translations: 2,715 keys in en, ta and hi. Initial JavaScript: 221.2 KB gzip. Playwright: 54 passed (1 new, `books.spec.js`: Karthik sets up the transport company's books, adds an account, asks to lock April 2026, Meenakshi approves it).
- **Development database:** `php artisan migrate` and `php artisan access:sync`; `php artisan db:seed` sets up the trust's books.

### Phase 2 M5 part D – the registers on paper (decision 109)
- **Registers** (new, in the menu; Principal, Vice Principal and School Admin; also **Print the TC register** on the TC register): the **Admission and Withdrawal Register** of the students admitted in a period, and the **TC register** of the TCs issued in one. The current year is chosen to begin with; any dates can be given. English, Tamil or Hindi. Each downloads as a PDF.
- **The Admission and Withdrawal Register:** one line per student, by admission number: the admission (date, class, previous school and its TC), name and regional name, parents and occupation, address, date of birth in figures and words, religion, category, community, mother tongue, EMIS; the leaving (date, class, reason, how they left) and the TC. Under **Remarks and amendments:** each leaving and return when there was more than one step, cancelled TCs with why, and every later change to the admission's details with its date, the value before and after, and the reason (a correction's reason is now kept with it). So a register entry is never silently overwritten on paper.
- **The TC register:** each TC by number with the student, father, class left, dates, reason, where going, Issued or Cancelled (with when and why), and a column for who received it.
- **Layouts:** general ones, A4 landscape, until a Tamil Nadu sample arrives (document 19, item 23); a school fits its own form in **Document templates**, where both registers now appear. They are drawn the same way as the TC, but are never numbered or kept and have no QR code.
- **Each printing** is in the audit log (Register printed: which register, language, lines and period). A printing is refused in a support session, and above 2,000 lines (print a shorter period).
- **Not yet:** address changes are not listed as amendments (the current address is printed); the class at a leaving is that year's class, so a student re-admitted into another class in the same year shows the later one. Noted in decision 109.
- **M5 is built:** all four items in `docs/PLAN.md` are ticked; with M4 and M5, Phase 2's exit criteria are met (600-student import and rollback, a TC in English and Hindi, rollover without touching history).
- **Tests:** Pest 516 passed (3 new; six tests listing role permissions updated). Larastan and Pint are clean. ESLint is clean. Translations: 2,615 keys in en, ta and hi. Initial JavaScript: 216.3 KB gzip. Playwright: 53 passed (1 new, `registers.spec.js`: Priya goes from the TC register to Registers, is asked for a missing date, prints 2026-27's Admission and Withdrawal Register in English and the TC register in Tamil). The default layouts were drawn and looked at in English and Tamil; column widths were changed so dates and Tamil headings fit.
- **Development database:** `php artisan access:sync` (already run here).

### Phase 2 M5 part C – promotion into the next year (decision 108)
- **Year-end promotion** (new, in the menu; Principal and School Admin) walks the year end in four steps: the next year (2027-28 is already planned in the demo), copying this year's sections, class subjects, batches and teachers into it, promoting each section, then opening the next year, making it current and closing this one.
- **A section's page** proposes the usual decision for everyone: up to the section of the same name in the next class, or passing out of Class 12. The office changes the exceptions (**Keep back**, another section, **Decide later**) and saves. Each student promoted or kept back gets a 2027-28 enrollment with their house and the subject choices the new class still offers; the roll number is given in the new year.
- **History untouched:** this year's enrollment keeps its class, section and roll number and is only marked promoted, kept back or passed out, with a link to the new one. Class lists and the student list still show them for 2026-27, with the decision under the name on the class list. Students who pass out become alumni, and can still be given a TC.
- **Take back:** each save is listed on the section's page and can be taken back with a reason, until the new year's roll numbers, houses, subjects or batches are given. The new enrollments are cancelled, never deleted, and the students can be promoted again.
- **Not yet:** a compartment decision (use **Decide later** until the re-exam), balancing sections, the dues column, fee plans and arrears (with Fees), and promotion from results (Phase 5). A promoted student cannot be withdrawn before the old year ends (take the promotion back first); noted in decision 108.
- **Phase 2 exit check:** "rollover creates next year's enrollments without touching history" is met: feature tests check the old enrollment's class, section, roll number and dates stay as they were and the decisions cannot be changed or deleted, and a browser journey runs the whole year end.
- **M5's third item in `docs/PLAN.md` is ticked.**
- **Tests:** Pest 513 passed (5 new; four tests listing role permissions updated). Larastan and Pint are clean. ESLint is clean. Translations: 2,590 keys in en, ta and hi. Initial JavaScript: 215.1 KB gzip. Playwright: 52 passed (1 new, `year-end-promotion.spec.js`, named to run last because it copies sections into 2027-28: Priya copies the sections, promotes Class 9 B with one kept back and one left for later, takes it back, promotes everyone, and passes out Class 12 Commerce A).
- **Development database:** `php artisan migrate` (already run here) and `php artisan access:sync` (already run here).

### Phase 2 M5 part B – the Transfer Certificate (decision 107)
- **On a student's page, Transfer certificates → Prepare a TC** (Principal and School Admin): the language (English, Tamil or Hindi), last day attended, date of application, reason, where they are going, conduct, whether qualified for promotion, and working days and days present (typed until attendance is kept here). Names, parents, date of birth in figures and words, admission, class, section, medium, subjects, EMIS, PEN and APAAR ID come from the records. It goes to the Principal; nothing happens before.
- **The Principal approves it in My approvals:** the TC takes the next number (TC/0001 onwards; a school continues its own series in Number series), its PDF is drawn and kept with a QR code, and the student is transferred (their class closes on the last day). A student already withdrawn or struck off can be given a TC too. If the student's records change while it waits, the request goes out of date and is asked for again.
- **Ask to cancel**, with a reason, also goes to the Principal. A cancelled TC keeps its number; its QR code then says cancelled; a corrected one takes a new number.
- **TC register** (new, in the menu; Principal, Vice Principal, School Admin): every TC by number, with its status, PDF and why it was cancelled; also those waiting or not issued.
- **The layouts:** one A4 page each in English, Tamil and Hindi; **Document templates** (now on) changes them. On a Tamil TC the date of birth in words is in English until a Tamil reader checks the number words.
- **Not yet:** checks for fee dues and library books (with those modules), the caution deposit refund and duplicate TCs (with Fees), the printed TC register (part D), and the teachers' view of their own students' TCs.
- **Phase 2 exit check:** "a TC prints in English and Hindi" is met: feature tests draw both through the real PDF service and check the Devanagari font was used (and the Tamil font for a Tamil TC).
- **M5's second item in `docs/PLAN.md` is ticked.**
- **Tests:** Pest 508 passed (3 new; six tests listing role permissions updated). Larastan and Pint are clean. ESLint is clean. Translations: 2,505 keys in en, ta and hi. Initial JavaScript: 210.5 KB gzip. Playwright: 51 passed (1 new: Priya prepares a Hindi TC for a Class 9 A student, Meenakshi approves it, the PDF opens and the TC is in the register). Found while building: today's date was refused as the last day (it was compared with midnight in Indian time); fixed, with a test.
- **Development database:** `php artisan migrate` (already run here) and `php artisan access:sync`.

### Phase 2 M5 part A – leaving and re-admission (decision 106)
- **M5 is built in parts:** A here; B the Transfer Certificate; C promotion and the year-end rollover; D the Admission and Withdrawal Register. Section transfer was already built with the class lists (decision 92).
- **On a student's page, Leaving and coming back:** **Withdraw or strike off** (withdrawn by the parents, or struck off the rolls) with a date and a reason. The date falls between the day they joined this year's class and today (and within the year). Their enrollment for the year closes on that date: they leave the year's list, the class lists and their teachers' view. **Students → Show only → Who left this year** lists them.
- **Re-admit:** back into a section of a year not closed, from a date not before they left; this year's enrollment opens again (its roll number given anew), with the same admission number.
- **History:** every leaving and return with its date, reason and who did it, on the student's page; kept for good (the database refuses changes and deletions).
- **Who may:** Principal and School Admin (`students.leaving.manage`); others with the full profile see the history. No approval for withdrawal or strike-off; leaving with a TC is approved by the Principal (part B).
- **M5's first item in `docs/PLAN.md` is ticked.**
- **Tests:** Pest 505 passed (3 new; four tests listing role permissions updated). Larastan and Pint are clean. ESLint is clean. Translations: 2,440 keys in en, ta and hi. Initial JavaScript: 207.9 KB gzip. Playwright: 50 passed (1 new: Priya withdraws a Class 1 B student, finds her under Who left this year, and re-admits her).
- **Development database:** `php artisan migrate` and `php artisan access:sync`.

### Phase 2 M4 part B – the staff importer (decision 105)
- **Import data → Staff:** each row adds a member of staff, with designation and department by their names (a name the school lacks is a row to fix), dates, Aadhaar's last four digits, address and the school's own fields; the employee number of the series unless typed. Warned: a mobile number or email someone on the staff already has.
- **Not in the file:** PAN and bank accounts (they need the password), whom each reports to, and sign-ins (given one by one).
- **Taking it back** cancels the records (never deleted) and frees their employee numbers; refused once anyone has been changed, given work or a sign-in.
- **M4 is built:** both items in `docs/PLAN.md` are ticked; the opening fee balances importer is moved to Phase 4a M3, after the charge posting API.
- **Tests:** Pest 502 passed (2 new). Larastan and Pint are clean. ESLint is clean. Translations: 2,422 keys. Initial JavaScript: 207.0 KB gzip. Playwright: 49 passed (1 new: Priya imports a PRT and a driver from a CSV, finds the teacher in the staff list, and takes the import back).
- **Development database:** `php artisan migrate`.

### Phase 2 M4 part A – import screens and students with parents (decision 104)
- **M4 is built in parts:** A here; B the staff importer. **Opening fee balances wait for Fees (Phase 4a):** a balance is a fee charge, and charges are written only through the charge posting API, which comes with Fees (rule 8).
- **Import data** (new, in Settings): **Students with parents** with **Download the template** and **Import a file** (Excel or CSV), and the latest imports.
- **An import's page** follows its steps: **Match the file's columns** (proposed from the headers: "Adm No", "Std", "Sec", "DOB", "Father's name" and the like are understood, and the school's last matching is remembered); the dry run, with ready rows, rows to look at, rows to fix and what to do in each, and **Download the rows to fix**; **Import N rows**; **Take this import back**.
- **Each row** admits a student into a section of the current year, with the profile, the school's own fields, and a father, mother and other guardian. Parents with the same number and name are one guardian, so brothers and sisters share them. Checked before anything is saved: the section, the dates, numbers already given here or earlier in the file, a parent's name with their number. Warned: a parent's number another guardian already has; the same name and date of birth twice.
- **Taking an import back** cancels its students: kept for the record (they are never deleted) and left out of every list, search and count; their admission numbers, APAAR IDs and PENs are free to import again; their parents unlinked. Refused once any of the students has been changed.
- **Phase 2 exit check, first half:** a feature test imports a 600-student file with errors reported row by row (six rows to fix, in the error file by row number), imports the other 594 and rolls them all back. TC and rollover (M5) are the other half.
- **Tests:** Pest 500 passed (3 new, the 600-student test among them, about 17 seconds). Larastan and Pint are clean. ESLint is clean. Translations: 2,422 keys in en, ta and hi. Initial JavaScript: 207.0 KB gzip. Playwright: 48 passed (1 new: Priya imports four students from a CSV, one with a section the school lacks, imports the three, finds one in search, and takes the import back). Once, during the full run, the "usual items" journey missed its "2 rooms added." message; it passed alone and in the next full run.
- **Test memory:** `phpunit.xml` now allows 1 GB; the full suite ran past 512 MB.
- **Development database:** `php artisan migrate` and `php artisan access:sync`.

### Phase 2 M3 part D – staff sign-ins and teachers' own view (decision 103)
- **Sign-in** on a staff member's page (Principal and School Admin give it): choose roles; the sign-in uses the record's mobile number or email. Someone who already signs in (a teacher who is also a parent here) stays one person with one more role. An **invitation** goes by email (or SMS): a link to choose a password, valid 72 hours. **Send the invitation again**, **End the sign-in** with a reason; relieving ends it too. The card shows the sign-in, its roles, and whether a password has been chosen.
- **My staff record** (profile menu): a member of staff's own record and this year's teaching.
- **Class and subject teachers** see on **Students** only the students of the sections they are class teacher of or teach a subject in, and their batches' members; anyone else is not found; no export, documents or changes. A class teacher also sees her class's guardians. Taken off a class, she no longer sees it.
- **Differs from documents 04 and 07:** the invitation is the password link that already exists (decision 74), valid 72 hours, not a separate invitations table valid 7 days.
- **Not yet:** the class teacher's changes to her section, and allergies and emergency contact for her (with attendance); bulk invitations after an import (M4).
- **Demo data:** Meenakshi, Karthik, Mary and Divya at Chennai are linked to staff records; Divya is a Languages teacher and class teacher, to try the teacher's view.
- **M3 is built:** the three M3 items in `docs/PLAN.md` are ticked.
- **Tests:** Pest 497 passed (3 new; the demo data check extended; the old class teacher check now expects an empty list instead of a refusal; role permission lists updated). Larastan and Pint are clean. ESLint is clean. Translations: 2,349 keys in en, ta and hi. Initial JavaScript: 203.6 KB gzip. Playwright: 47 passed (2 new: Priya gives a PGT teacher a sign-in as Subject Teacher; Divya sees only her sections, her class's guardians and her own record). The shell journey now changes Karthik's roles instead of Divya's, so Divya stays a class teacher for hers.
- **Development database:** `php artisan migrate` and `php artisan access:sync`; `php artisan db:seed` on a fresh database for the demo links.

### Phase 2 M3 part C – class teachers and subjects (decision 102)
- **Class teachers and subjects** (new, under Staff): a year's sections, each showing its class teacher and how many of its subjects have a teacher ("8 of 10 subjects"). Open a section to choose its class teacher and the teacher of each subject (with its choice group and periods a week), and save. **Batches** gives each batch its teacher. **Workload** lists every working teacher: class teacher of, subjects by section, batches, and periods a week ("+" where a class's list has no periods for a subject).
- **Copy from another year** gives sections and batches of the same name the same teachers, where nobody is given yet and the teacher still works here.
- **A teacher's page** shows **This year's teaching**.
- **Rules:** only working teaching staff; only subjects on the class's list; a change keeps who taught before (the old row is ended, not changed); nothing in a closed year changes, and the database refuses it too; relieving a teacher ends what she was given.
- **Who may:** choose: Principal, Vice Principal, School Admin; see: everyone with staff records.
- **Order changed:** class teachers' and subject teachers' view of their own students needs their login linked to their staff record, so it comes with part D.
- **Differs from document 04:** one table owned by Staff for class, subject and batch teachers, with history, instead of a column on sections and batches (decision 102).
- **Demo data:** class teachers for 37 sections while teachers last, every subject and batch a teacher; Chennai's Class 6 B left empty for trying by hand.
- **M3's second item in `docs/PLAN.md` is ticked.**
- **Tests:** Pest 494 passed (3 new; the demo data check extended; six tests listing role permissions updated). Larastan and Pint are clean. ESLint is clean. Translations: 2,324 keys in en, ta and hi. Initial JavaScript: 202.3 KB gzip. Playwright: 45 passed (1 new: Priya gives Class 6 B a class teacher and a maths teacher and sees them in the workload).
- **Development database:** `php artisan migrate` and `php artisan access:sync`; `php artisan db:seed` on a fresh database for the demo allocations.

### Phase 2 M3 part B – qualifications, documents, PAN and bank (decision 101)
- **On a member's page:** **Qualifications and training** (degree, teaching eligibility such as B.Ed or CTET, or a training with its hours; a copy optional), with each year's training hours added up; **Documents** (appointment letter, experience certificate, police verification, medical fitness and others, with the file and an expiry date: marked expired, running out within 60 days, or valid). Both are verified with the original and removed with a reason.
- **Police verification** date on the record: typed, or set when a police verification certificate is added. **Aadhaar** keeps its last four digits.
- **Staff list → Needs attention:** police verification not done, or a document expired or running out.
- **PAN and bank account** (HR Manager, Accountant, Principal): shown masked; **Show the full numbers** shows them, and each look is logged; **Change details** asks for the password again. Encrypted in the database; two staff cannot share a PAN.
- **Differs from document 08:** the Principal also sees PAN and bank, so that someone in the school can give the Accountant and HR Manager roles (nobody gives what they do not hold). The School Admin can no longer give those two roles; the Principal does.
- **Demo data:** teachers' degrees and B.Ed (some CTET or TNTET), half with a 2026 training; about four in five staff police verified; PAN and bank for the principal and office staff. Karthik (Accountant) can try PAN and bank.
- **M3's first item in `docs/PLAN.md` is ticked.**
- **Tests:** Pest 491 passed (3 new; the demo data check extended; the Principal's permission list updated). Larastan and Pint are clean. ESLint is clean. Translations: 2,292 keys in en, ta and hi. Initial JavaScript: 200.9 KB gzip. Playwright: 44 passed (2 new: Priya finds staff without police verification, adds a CTET pass and a police verification certificate, and one fewer is listed; Karthik shows the Principal's PAN, is refused a wrong password, and changes her bank branch).
- **Development database:** `php artisan migrate` and `php artisan access:sync`; `php artisan db:seed` on a fresh database for the qualifications, police verification, PAN and bank of the demo staff.

### Phase 2 M3 part A – staff records (decision 100)
- **M3 is built in parts:** A here; B qualifications and documents; C class teachers and subject teachers; D staff logins, and with them teachers' own students (decision 102).
- **Staff** (new, in the menu): working staff by name, with photo, employee number, designation, department, mobile number (tap to call) and teaching or not; filters by department, designation, type and status (working, relieved). **Add staff** takes the next employee number (001 onward; the prefix is set on Settings → Number series) unless one is typed.
- **A member's page:** work (type, classification such as TGT or PGT, designation, department, reports to, who reports to them, joining and confirmation dates) and personal details (gender, date of birth, address, the school's own fields). **Change details** and **Relieve** (last working day and reason): a relieved record stays, no longer changes, and is listed under relieved staff.
- **Settings → Departments and designations:** add, rename, archive and bring back; **Add the usual departments / designations** ticks from 15 and 26 common ones. Someone with an archived one keeps it.
- **The directory:** the Receptionist, Gate Security, Librarian, Transport Manager and Store Manager see working staff's names, designations, departments, mobile numbers and photos, nothing else. Search (Ctrl+K) finds staff too.
- **Who may:** see: Principal, Vice Principal, School Admin, Academic Coordinator, Exam Controller, Accountant, HR Manager; add and relieve: Principal, School Admin, HR Manager; change: those and the Vice Principal. Teachers see their own record with logins (part D).
- **Not yet:** export of the staff list; qualifications, documents, PAN, Aadhaar and bank details (part B).
- **Demo data:** usual departments and designations; 34 working staff at Chennai (Meenakshi Sundaram is the Principal; one PRT relieved in May) and 24 at Madurai.
- **Tests:** Pest 488 passed (4 new, with the demo data check; four tests listing a role's permissions, the search test and the "no permissions" test updated; a console test that read audit entries without ordering them, and so failed now and then, now orders them). Larastan and Pint are clean. ESLint is clean. Translations: 2,236 keys in en, ta and hi. Initial JavaScript: 198.6 KB gzip. Playwright: 42 passed (1 new: Priya finds the Principal, adds a maths teacher as employee 036, moves her to science, relieves her for a reason, and adds and archives a Robotics department). The phone menu journey now checks a link near the top, since the longer menu scrolls.
- **Composer:** `composer test` now allows 15 minutes; the suite passed Composer's default of 5.
- **Development database:** `php artisan migrate` and `php artisan access:sync`; `php artisan db:seed` on a fresh database for the demo staff.

### Phase 2 M2 part E3 – search across the school (decision 99)
- **Search** in the top bar, or Ctrl+K (⌘K) on any screen: type part of a name, an admission number or part of a mobile number. Students and guardians are found in groups; arrow keys move, Enter opens the page, Esc closes.
- **Students** by name, name in the regional language, or admission number (an exact number first); those who see the whole profile also by APAAR ID, PEN or EMIS. **Guardians** with a child here, by name or mobile number, shown with their children.
- **Only what the person may see:** the Nurse and other basic-view roles find students only; someone with neither students nor guardians has no search box. Another campus of the trust finds nothing of this one.
- **Differs from the plan:** matching is by part of a name or number, not PostgreSQL full-text search, which cannot find part of a word. Fast enough for a school's few thousand records; an index or search engine only if a school outgrows it.
- **M2 is built:** the four M2 items in `docs/PLAN.md` are ticked.
- **Tests:** Pest 484 passed (2 new; the feature switch test updated). Larastan and Pint are clean. ESLint is clean. Translations: 2,144 keys in en, ta and hi. Initial JavaScript: 195.3 KB gzip. Playwright: 41 passed (2 new: Priya opens search with Ctrl+K, finds a Class 2 A student by admission number and opens her page with Enter, and is told when nothing is found; a class teacher has no search). Two journeys looked for the student and guardian search boxes by the label "Search", which now also matches the top bar's button; they now ask for the search box.
- **Found on the way:** the screen takes what to show from the sign-in answer, where the person's school was not yet settled, so the search box was missing until the page was reloaded. The list of what can be searched is now worked out from the same permissions the answer already carries; a test checks the sign-in answer.

### Phase 2 M2 part E2 – corrections through approval, bulk update (decision 98)
- **Corrections:** on **Change details**, a change of name, date of birth or category is not saved at once. The form asks why (such as the certificate it follows), saves the other changes, and sends the correction to the Principal. The student's page shows it waiting, with what changes, who asked and why. The Principal approves or rejects it in **My approvals**, which reads each field as "before → asked". Approved, the student changes, and the audit log records it by the Principal. Rejected or withdrawn, nothing changes. One waits at a time. If the student's name, date of birth or category changes another way meanwhile, the correction is out of date and is not applied.
- **My approvals is on** in the menu, now that a workflow exists.
- **Bulk update:** on Students, tick students (up to 100, a page at a time), **Change for the selected**, choose a field and a value: house, mother tongue, nationality, religion, RTE, minority, BPL, or one of the school's own fields. Each student is changed and audited as if by hand. Name, date of birth and category are not offered.
- **Not built:** the screen to change who approves (Settings → Approval workflows; the API exists). Every school keeps the Principal as the approver until it comes. A Principal's own correction waits for another Principal or a stand-in.
- **Found on the way:** the approval's details were shown in PostgreSQL's order instead of the module's; fixed in the engine for every workflow.
- **Tests:** Pest 482 passed (3 new; the feature switch test, the approval workflow test and the student edit test updated: the edit test now changes the name in the regional language, since the name needs approval). Larastan and Pint are clean. ESLint is clean. Translations: 2,133 keys in en, ta and hi. Initial JavaScript: 194.8 KB gzip. Playwright: 39 passed (1 new: Priya sets the mother tongue of two Class 4 B students at once, asks for a name correction, is asked for the reason, and Meenakshi approves it in My approvals; the name changes).
- **Development database:** `php artisan migrate`.

### Phase 2 M2 part E1 – filters, export and the basic view (decision 97)
- **Part E is split in three:** E1 here; E2 bulk update and corrections through approval; E3 global search (Ctrl+K) across students and guardians.
- **Filters** on Students, for those who see the whole profile: gender, category, house, **Show only** (admitted under RTE, with a disability, admitted this year) and **Missing** (Aadhaar, APAAR ID, PEN, state student ID, photo, blood group). **Clear filters** puts them back. The search also finds an exact APAAR ID, PEN or EMIS number.
- **Export:** downloads the list as filtered, in Excel or CSV: the profile's fields, house and roll number, and the school's custom fields (sensitive ones only for those who may see them). Aadhaar is masked; the full number never leaves. For the Principal and the School Admin (who may take personal data out); logged with its filter; up to 1,000 students at a time.
- **The basic view** (name, photo, admission number, class, section, roll number): for the Cashier, Receptionist, Admission Counselor, Librarian, Nurse and Gate Security. They find students by name, class or admission number, without date of birth, other details, documents or export. The Nurse also sees medical details; the Cashier and Receptionist also see guardians. Roles that see the whole profile hold it too, so the School Admin can still give these roles.
- **Differs from document 08:** the Vice Principal does not export yet: exporting personal data is the Principal's and School Admin's.
- **Demo data:** a Nurse at Chennai, Mary Joseph (`mary@srividya.example`).
- **Tests:** Pest 479 passed (3 new; six tests that list a role's permissions updated, and one that needed a role with no permissions now uses the Store Manager). Larastan and Pint are clean. ESLint is clean. Translations: 2,108 keys in en, ta and hi. Initial JavaScript: 193.5 KB gzip. Playwright: 38 passed (2 new: Priya filters Class 3 A to its girls and exports them as CSV, and the file has exactly those; Mary finds a Class 3 B student and sees only the basic details with the medical details).
- **Development database:** `php artisan access:sync` (new permission and role changes); `php artisan db:seed` on a fresh database for Mary.

### Phase 2 M2 part D2 – the full Aadhaar number (decision 96)
- **The product owner decided (07/12/2026):** a school may keep the full Aadhaar number, switched on in Settings → Modules; closure messages wait for an SMS or WhatsApp provider.
- **Settings → Modules is on** (it was behind its build switch). It lists **Students** as always on, with **Full Aadhaar number** under it, off in every school to begin with. The School Admin and the Principal switch it; switching off asks for a reason.
- **Where it is on:**
  - The student form asks for the whole 12-digit number instead of the last four digits. A mistyped digit is refused: the last digit is a check digit, as on every real Aadhaar.
  - Two students of the school cannot have the same number.
  - On the student's page it shows as XXXX-XXXX-1234. The **School Admin** may press **Show the full number**; each look is written to the audit log. The Principal and everyone else see only the masked number. Not during a support session.
  - To change it, type the new number; leave the field empty to keep it; **Remove the Aadhaar number** clears it.
- **Switched off:** the numbers stay encrypted in the database but are not shown to anyone, and a whole number cannot be typed; switched on again, they are back. Erasing them on request comes with data rights (document 15).
- **Found on the way:** with the part off, a School Admin could not give the School Admin role, because the role now has a permission that is off. Every optional module would have met this. Giving a role now counts what the giver's own roles hold, including permissions of something switched off here (decision 96).
- **Demo data:** off everywhere. As Priya at Chennai, switch it on and try it ([docs/LOCAL_SETUP.md](LOCAL_SETUP.md)).
- **Tests:** Pest 476 passed (4 new; six tests that list every feature or permission updated). Larastan and Pint are clean. ESLint is clean. Translations: 2,084 keys in en, ta and hi. Initial JavaScript: 192.5 KB gzip. Playwright: 36 passed (1 new: Priya switches on the full Aadhaar number, is refused a mistyped one, keeps the right one for a Class 4 A student, shows and hides it, and switches it off for a reason, after which it is no longer offered).
- **Phase 1b M5:** its last item (a browser journey for Settings → Modules) is ticked with this journey; an optional module's own journey comes with the first one.
- **Development database:** `php artisan migrate` and `php artisan access:sync`.

### Phase 2 M2 part D1 – pickup persons, medical details, documents (decision 95)
- Part D is split: **D1** here; **D2** (the full Aadhaar number) above.
- **Pickup persons** (on a student's page, under the guardians): people other than guardians who may collect the student, such as a grandparent or the van driver, with name, relation, mobile, a photo for the gate and an optional last date. Removed with a reason; removed and expired ones are kept below as past pickup persons.
- **Medical details** (on a student's page, for the Principal and the Nurse): allergies, conditions, medicines, vaccinations, family doctor and emergency contact, encrypted in the database. They are fetched only when someone presses **Show medical details**, and each look is written to the audit log with who looked. Changes are logged without the values. Not during a support session. The Nurse can open a student's page only once the basic view of students for her role comes (part E), so for now the Principal uses it.
- **Documents** (on a student's page): birth, transfer, community, income and nativity certificates, marks statement, medical and disability certificates, or other; with the certificate number and the file (PDF or picture, up to 5 MB). **Verified with the original** records who and when. Removed with a reason; the file stays. An Aadhaar card copy is not offered: it carries the full number, which D2 decides on.
- **Demo data:** a Principal at Chennai, Meenakshi Sundaram (`meenakshi@srividya.example`), to try medical details; medical details for about one student in ten; a pickup person for about one in fifteen.
- **Tests:** Pest 472 passed (3 new). Larastan and Pint are clean. ESLint is clean. Translations: 2,071 keys in en, ta and hi. Initial JavaScript: 191.5 KB gzip. Playwright: 35 passed (2 new: Priya adds and verifies a birth certificate and a grandmother with her photo, then removes both; Meenakshi shows a student's medical details and records an allergy). The guardians journey now finds the guardian by relation and page address, since demo names can repeat between families.
- **Decisions for D2** (decision 95) were answered on 07/12/2026: the full Aadhaar number through Settings → Modules (built, D2 above); closure messages wait for a provider (decision 96).
- **Development database:** `php artisan migrate` and `php artisan access:sync`; `php artisan db:seed` on a fresh database for the new demo principal and data.

### Phase 2 M2 part C – guardians (decision 94)
- **A student's page** has **Guardians** and **Brothers and sisters**.
  - Each guardian shows the relation, mobile (tap to call) and what they are for this student: primary contact, pays fees, lives with, may collect, or under a custody restriction (with its note, in red).
  - **Add a guardian** starts from the mobile number. If the trust already has guardians with that number, they are offered first with their children here ("Link R. Murugan"); otherwise, or by choice, a new guardian is added. Nothing is linked without a person choosing it.
  - **Change** how a guardian is linked; **Unlink** for a reason (School Admin only). Unlinked guardians stay under "past guardians" with who, when and why.
  - The first guardian is the primary contact; making another one the primary contact moves it. A custody restriction takes away primary contact and collecting.
  - **Brothers and sisters** are the school's students who share a guardian, with whom they share.
- **Guardians** (new, in the menu) lists the school's guardians, searched by name or mobile number. Each opens the **family view**: details, children at this school with class, the children's other guardians, and unlinked children. **Change details** asks for a reason when the mobile number changes; the reason is kept in the audit log.
- **One guardian for the whole trust:** a parent with children at Chennai and Madurai is one record. Each campus sees only its own children: Madurai finds the father by his number but not his Chennai daughter. Another trust does not find him at all.
- **Who may:** see: Principal, Vice Principal, School Admin, Accountant, Counselor; add: Principal, School Admin; change: Principal, Vice Principal, School Admin; unlink: School Admin.
- **Differs from document 04** (decision 94): links are per school; no stored families yet (read from shared guardians until fees need a fixed family); portal access, PAN and custom fields on guardians come later. Documents 03, 04, 06 and 08 are updated.
- **Demo data:** a father and a mother for every student, mothers sharing the father's number in about half the families, about one child in seven a brother or sister of another, one family with a child at each campus, and one Chennai father under a custody restriction.
- **Tests:** Pest 469 passed (4 new, plus the demo data check). Larastan and Pint are clean. ESLint is clean. Translations: 2,002 keys in en, ta and hi. Initial JavaScript: 188.8 KB gzip. Playwright: 33 passed. New journey: Priya at Chennai finds a Class 8 child's guardian by the mobile number while adding a guardian to a Class 6 child, links them (the two now show as brother and sister), puts a custody restriction on the link, unlinks it for a reason (kept as a past guardian), and on the family view changes the guardian's number with a reason.
- **Development database:** `php artisan migrate` and `php artisan access:sync`; `php artisan db:seed` on a fresh database for the demo guardians.

### Phase 2 M2 part B – class lists (decision 92)
- **Class lists** (new, in the menu under Students) shows one year's sections with how many students have a roll number, a house and their subject choices ("12 of 13"), and the year's batches with how many members.
- **A section's page** lists its students by roll number, with house and a column for each choice group (such as Second language).
  - **Number the roll:** by name, girls first, boys first, or by admission number. Every student gets 1 onward; numbers given before are replaced.
  - **Fill in houses:** each student without a house gets the one with the fewest of their gender in the section, then in the year, so houses stay even.
  - **Choices:** pick each student's subject in each group and **Save choices**; only what changed is sent.
- **A batch's page** (also linked from Settings → Batches) lists its members.
  - **Add everyone who takes Hindi** for a language or elective batch; **Add students** section by section, with those who take the subject ticked and the others marked.
  - **Take out** a student. A language or elective batch refuses a student who does not take its subject.
- **A student's page** has a **This year** card: section, roll number, house, subjects (with any choice still to make), batches, and the **history of changes** (who, when, why).
  - **Change:** roll number, house, choices and batches. Changing a choice takes the student out of the batch for the old subject.
  - **Move to another section** of the same class: a date and a reason; the roll number is emptied.
- **The student list** shows the roll number and, for one section, sorts by it.
- **Who may change:** Principal, Vice Principal and School Admin (`students.enrollment.edit`); everyone who sees students sees the lists. Nothing in a closed year changes, and the database refuses it too.
- **Demo data:** every section of Chennai and Madurai is numbered with houses and choices, except Chennai's Class 6 B, left for trying by hand.
- **Data model:** `enrollment_subjects` holds only choices, by group; `batch_students` holds every batch's members (not a batch_id on the subject row, as document 04 first had: clubs are not subjects); `enrollment_events` is the history and can't be changed. Documents 04 and 08 are updated.
- **Tests:** Pest 464 passed (4 new, plus the demo data check). Larastan and Pint are clean. ESLint is clean. Translations: 1,907 keys in en, ta and hi. Initial JavaScript: 184.3 KB gzip. Playwright: 32 passed. New journey: Priya at Chennai numbers Class 6 B girls first, fills in houses, gives roll number 1 Hindi, adds her to the Class 6-8 Hindi batch (only she is ticked from 6 B), changes her roll number to 14 (shown in her history), and moves a Class 7 A student to 7 B for a reason.
- **Development database:** run `php artisan migrate` and `php artisan access:sync`; run `php artisan db:seed` on a fresh database to get the class lists in the demo data.

### Addition to M1 – the ready-made CBSE plan (decision 93)
- Asked for on 06/12/2026, for a school with no earlier year to copy from. Built on `feat/students`.
- **Subjects of each class** has **Use the CBSE plan**. After a confirmation it fills in the year's list of every class that has none yet:
  - Pre-primary to Class 8: English, a second language (Hindi or Tamil), from Class 6 a third (Sanskrit or French), Mathematics, Environmental Studies (up to Class 5), Science and Social Science (from Class 6), Art, Physical and Work Education.
  - Classes 9 and 10: CBSE's own subjects, with Hindi A or B, Tamil, Sanskrit or French; Mathematics Standard or Basic; and a skill subject.
  - Classes 11 and 12: English Core, and lists for the Science, Commerce and Humanities streams with their elective and fifth-subject choices.
- Subjects the school lacks are added with their CBSE codes. Lists already there are left alone, so it can be used after copying or typing some classes. Running it again adds nothing.
- **Left out:** other boards' plans, and streams of other names (such as Vocational).
- **Tests:** Pest 460 passed (2 new). Larastan and Pint are clean. ESLint is clean. Translations: 1,815 keys in en, ta and hi. Initial JavaScript: 179.6 KB gzip. Playwright: 31 passed. The presets journey now ends with Priya at Chennai using the CBSE plan: only Class 11 and 12 Humanities had no list, and Class 11 Humanities gets History, Political Science, an elective and a fifth subject.

### Addition to M1 – one-step presets (decision 91)
- Asked for on 06/12/2026: more of "Add the usual classes", wherever it fits. Built on `feat/students`.
- **Classes and rooms:**
  - **Streams, Shifts, Houses and Subjects** each have an **Add the usual …** button. It opens a tick list. Nothing is ticked to begin with; **Tick all** and **Untick all** help.
    - Streams: Science, Commerce, Humanities, Vocational.
    - Shifts: Regular 9:00–3:30, Full day 9:00–4:20, Early 8:00–2:30, Kindergarten 9:00–12:30, Morning 7:30–12:30, Afternoon 12:30–5:30. The attendance cut-off is left for the school.
    - Houses: four colour houses, and Tagore, Raman, Shivaji, Ashoka, each with a colour.
    - Subjects, with a **Board** choice: General (31 subjects by kind, short codes, no board codes) or CBSE (40 subjects with CBSE's names and codes, grouped Classes 9 and 10 and Classes 11 and 12). A subject the school has by the same name but without a board code is marked "Gets the board code" and only that code is filled in.
  - **Rooms** has **Add numbered rooms**: a name with # for the number ("Room #"), first and last numbers, kind and seats. It shows what it will add ("Adds Room 101 to Room 110: 10 rooms"); at most 50 at a time.
- **School calendar** has **Add the usual holidays**: Republic Day, Tamil New Year, May Day, Independence Day, Gandhi Jayanti and Christmas, those that fall in the year, all ticked to begin with. Lunar festivals (Pongal, Deepavali) are left out: their dates change each year.
- **What the school already has** is shown as "Already there" and cannot be ticked:
  - an item of the same name, or the same code;
  - for a holiday, an entry of the same title that day, or a whole-school holiday or closure covering it. Chennai's "Quarterly holidays and Gandhi Jayanti" covers 2 October, for example.
  - Asking twice adds nothing twice. Each item added is audited as if typed by hand.
- **Left out on purpose:** other boards' codes (State Board and CISCE could not be confirmed), lunar festivals, a whole scheme of studies per class (that is "copy from another year").
- **Tests:** Pest 458 passed (6 new). Larastan and Pint are clean. ESLint is clean. Translations: 1,810 keys in en, ta and hi. Initial JavaScript: 178.8 KB gzip. Playwright: 31 passed. New journey: Priya at Chennai adds Red and Blue House (Tagore shown as already there), Vocational, the Full day shift (Regular already there), CBSE's Information Technology and the CBSE code 006 for the school's Tamil, Rooms 113 to 116 (2 added, 113 and 114 exist), and Tamil New Year (the only usual holiday not yet in Chennai's calendar).

### Phase 2 M2 part A – students (decision 90)
- **Students** (a new item at the top of the menu) lists one academic year's students by class, section and name, 50 a page, opening on the current year. Choose a year or a section, or search by name, by the name in Tamil or by the exact admission number.
- **Admit a student** puts the student in a section of a year that is not closed, in one step: the student's record and that year's enrollment. The class is the section's.
- **Admission number:** the next of the school's series (0001 onward), unless the office types one for a student admitted before the school used Vidyamesh. Numbers are unique in the school, ignoring case; a number already typed by hand is skipped by the series.
- **Settings → Number series** (new) shows the series with its next number, and changes what comes before and after the number, the digits, when it starts again, and the next number (only forward). The setup wizard's number series step waits for receipt numbers (Phase 4a).
- **The profile:** full name with initials as the school writes it, name in the regional language, date of birth, gender, blood group, mother tongue, nationality, religion, social category, community, the last four digits of Aadhaar (shown as XXXX-XXXX-1234), APAAR ID, PEN, the state student ID (EMIS), RTE, minority, BPL, single girl child, disability (the 21 kinds UDISE+ asks), address, previous school, photo and the school's own custom fields.
- **A student's page** shows the profile and the class and section of each year. **Change details** edits everything but the year and section.
- **Custom fields are switched on:** Settings → Custom fields now has Students. A field marked sensitive is seen only by the Principal and School Admin, and never in a support session.
- **Rules:**
  - Students and enrollments are never deleted (the database refuses it).
  - One enrollment per student and year. It keeps its student and year, its section is of the same year, class and stream, and nothing in a closed year changes.
  - No student goes into an archived section, and a section with students cannot be archived.
  - Every change is audited, custom fields one by one.
- **Who:** Principal and School Admin admit; with the Vice Principal they change details. The Exam Controller, Accountant and Counselor only see. A class teacher sees nothing yet: their own section comes with class teachers (M3).
- **Not yet (later parts):** roll number and house (B), guardians and siblings (C), medical details, documents and pickup persons (D), corrections to name, date of birth and category through approval (E; until then they are changed directly and audited), and export (E). Withdrawal and TC are M5.
- **Demo data:** 604 students in 2026-27: 13 in each of Chennai's 28 sections and 10 in each of Madurai's 24. Many joined years ago in a lower class, so the admission numbers follow the order they joined. Madurai's Tamil-medium students have their names in Tamil.
- **Found on the way:** an unchanged address was logged as changed, because PostgreSQL keeps jsonb keys in its own order. Addresses and previous schools are now saved in that order.
- **Tests (end of part A):** Pest 452 passed (5 new for students and 1 for the demo data; four permission lists and the feature switch test updated). Larastan and Pint are clean. ESLint is clean. Translations: 1,773 keys in en, ta and hi (Tamil and Hindi are drafts for a native reader). Initial JavaScript: 175.9 KB gzip. Playwright: 30 passed. New journey: Priya at Chennai filters Class 6 A, adds a "Comes by school bus" field, puts "SVC/" before admission numbers, admits S. Nila with a photo (is told an Aadhaar of two digits is wrong), sees SVC/0365, her section and the masked Aadhaar, changes her blood group, and finds her by her Tamil name.

### Phase 2 M1 part E – the school calendar (decisions 85, 89)
- **Settings → School calendar** shows a year's weekly offs and its entries by date, with the working days of the year and each term, for the whole school or one class.
- **Weekly offs** belong to each year: weekdays off every week (Sunday by default) and which Saturdays of a month are off, such as the second and fourth.
- **Entries** are holidays, extra working days, events and sudden closures. Each runs over one or more days inside the year, for the whole school or some classes.
- **Working days**, in this order: a closure closes the school; an extra working day opens it; a holiday closes it; a weekly off closes it; otherwise it is open. Events change nothing. Attendance (M4) will use the same rule.
- **Rules:**
  - Entries are called off, never deleted. A called-off entry does not change.
  - Nothing in a closed year changes, and the database refuses it too.
  - A year's dates cannot move so as to leave an entry outside.
  - Every change is audited.
- **Permissions:** everyone in the matrix row may see it; the Principal, Vice Principal, School Admin and Academic Coordinator add and change; the first three call off. The table is `calendar_entries` with date ranges, not document 04's one-day `calendar_days` (decision 89; ERD updated).
- **Not yet:** telling parents of a sudden closure (with guardians, M2), cancelling that day's absence alerts (with attendance, M4), and copying the calendar into the next year (with the rollover, M5).
- **Demo data (2026-27):** Tamil Nadu holidays from Independence Day to Republic Day, the quarterly and half-yearly breaks, Pongal, a Saturday worked in place of Deepavali, special classes for Classes 10 and 12 during Pongal, Sports Day and Annual Day. Chennai is off on the second Saturday and lost 25 November to heavy rain; Madurai is off on the second and fourth Saturdays.
- **Tests (end of part E):** Pest 446 passed (3 new; the demo data test and five permission lists extended). Larastan and Pint are clean. ESLint is clean. Translations: 1,615 keys in en, ta and hi (Tamil and Hindi are drafts for a native reader). Initial JavaScript: 168.8 KB gzip. Playwright: 29 passed. New journey: Arun makes the second Saturday off and sees 287 working days drop to 276, adds the Pongal holidays (273), adds a Science exhibition for Class 10, which changes nothing, and calls off the Pongal holidays (276 again).

### Phase 2 M1 part D – batches (decisions 85, 88)
- **Settings → Batches** lists a year's batches: groups of students that cut across sections. Each has a name and a kind: language, elective, club, remedial or foundation. A language or elective batch names its subject; the others may.
- **Rules:**
  - A batch's name is unique in its year.
  - A batch keeps its year.
  - Batches are archived, not deleted.
  - Nothing in a closed year changes, and the database refuses it too.
  - Every change is audited.
  - A subject cannot be archived while an open year's batch is for it.
- **Copy from another year** adds that year's batches, leaving out names already there and batches whose subject is archived.
- **Not yet:** who is in each batch comes with enrollments (M2), and its teacher with staff (M3).
- **Demo data (2026-27):** both Sri Vidya schools have Class 6-8 Hindi, Class 6-8 Tamil, Class 9 Maths Remedial, Eco Club and Junior Robotics Club. Chennai also has NEET Foundation 9-10.
- **Tests (end of part D):** Pest 443 passed (3 new; the demo data test extended). Larastan and Pint are clean. ESLint is clean. Translations: 1,556 keys in en, ta and hi (Tamil and Hindi are drafts for a native reader). Initial JavaScript: 166.4 KB gzip. Playwright: 28 passed. New journey: Arun adds a Class 6 Hindi batch, is told a language batch needs its subject, chooses Hindi, adds Eco Club, then archives it and brings it back.

### Phase 2 M1 part C – subjects and the subjects of each class (decisions 85, 87)
- **Subjects** are a new tab on **Settings → Classes and rooms**. Each has a name, a name in the regional language, an optional short code, an optional board code (such as CBSE 184) and a kind: scholastic, language, co-scholastic or activity.
- **Settings → Subjects of each class** shows, for a year, what each class takes in order (the report card's order). A senior class also shows what each stream takes in addition. Editing a class sends its whole list.
- **Choices:** subjects with the same group name, such as "Second language" or "Elective", are a choice, and each student takes one of them. A group needs two subjects at least. Each student's own choice comes with enrollments (M2).
- **Rules:**
  - A subject is either the whole class's or a stream's, not both.
  - Streams only for senior secondary classes.
  - A subject taken off a class is archived on it and comes back if added again, so later marks keep pointing at it.
  - Nothing in a closed year changes, and the database refuses it too.
  - Every change is audited with the list before and after.
- **Copy from another year** brings in each class's list with groups, periods and order. A class that already has a list this year is left alone.
- **Effect on parts A and B:** a class, stream or subject cannot be archived while an open year's class list uses it.
- **Demo data (2026-27):** 15 subjects at each Sri Vidya school, with Tamil names where a Tamil school prints them.
  - **LKG and UKG:** English, Tamil, Mathematics and Art Education.
  - **Classes 1 to 10:** English, a choice of Tamil or Hindi, Mathematics, Science, Social Science and Physical Education.
  - **Classes 11 and 12 (Chennai):** English and a language for the whole class. Science adds Physics, Chemistry and Mathematics, with a choice of Biology or Computer Science. Commerce adds Accountancy, Business Studies and Economics, with a choice of Mathematics or Computer Science.
- **Tests (end of part C):** Pest 440 passed (5 new; the demo data test extended). Larastan and Pint are clean. ESLint is clean. Translations: 1,525 keys in en, ta and hi (Tamil and Hindi are drafts for a native reader). Initial JavaScript: 165.1 KB gzip. Playwright: 27 passed. New journey: Arun adds English, Tamil and Hindi, gives Class 6 English with Tamil in a "Second language" group, is told a group of one is no choice, puts Hindi in it too, and saves.

### Phase 2 M1 part B – sections of each academic year (decisions 85, 86)
- **Settings → Sections** shows one academic year's sections, opening on the current year. Each section has its class (and stream for Classes 11 and 12), shift, medium, seats and room.
- **Adding:** several sections of a class at once ("A, B, C") with the same shift, medium and seats. A room is given to one section at a time.
- **Copy from another year:** brings in that year's sections with their stream, shift, medium, seats and room. Sections the year already has, and those whose class, stream or shift is archived, are left out. A room already taken is dropped. The class teacher will not be copied.
- **Rules:**
  - A section keeps its year and class.
  - Its name is unique in its class and stream.
  - A room holds one section per shift, so morning and afternoon sections can share a classroom.
  - Streams are only for senior secondary classes.
  - The medium is one of twelve Indian languages, English included.
  - Sections are archived, never deleted.
  - Nothing in a closed year changes.
  - The database holds these rules too, and every change is audited.
- **Effect on part A:** a class, stream, shift or room can no longer be archived while a section of a year not closed uses it. What a closed year used doesn't count.
- **Who:** the same permissions as part A. A class teacher sees sections and can choose a year without seeing the academic years page: the list of sections brings the years with it.
- **Demo data (2026-27):**
  - **Chennai:** A and B of each class to Class 10, then Science A and Commerce A in 11 and 12.
  - **Madurai:** English-medium A in the morning and Tamil-medium B in the afternoon, sharing a classroom.
- **Not yet:** the class teacher (M3), students in sections (M2), and refusing to archive a section with students (M2).
- **Tests (end of part B):** Pest 435 passed (5 new; the demo data test extended). Larastan and Pint are clean. ESLint is clean. Translations: 1,480 keys in en, ta and hi (Tamil and Hindi are drafts for a native reader). Initial JavaScript: 162.9 KB gzip. Playwright: 26 passed. New journey: Arun adds Class 6 A and B at once, gives B Tamil medium and the Physics Lab, and is told the lab is taken when he tries it for A in the same shift.

### Phase 2 M1 part A – classes, streams, shifts, houses and rooms (decision 85)
- **Settings → Classes and rooms** has a tab for each of the school's lists:
  - **Classes:** name, short code, stage, level and the class students are promoted to. **Add the usual classes** adds Pre-KG to Class 12, or any run of them, in one step, each promoted to the next. Classes the school already has are left alone.
  - **Streams:** such as Science, Commerce and Humanities.
  - **Shifts:** start and end time, and the attendance cut-off that attendance will read.
  - **Houses:** name and colour.
  - **Rooms:** classroom, lab or hall, with seats.
- **Nothing is deleted.** An item is archived and can be brought back. A name (and a class's short code) is unique only among the items not archived. A class that another class is promoted to cannot be archived until that is changed. One whose name has since been taken cannot be brought back. The database refuses deletion too. Every change is audited (added, changed, archived, brought back).
- **Who:** Principal, Vice Principal and School Admin add and change (`school.structure.manage`). Only the Principal and School Admin archive (`.archive`). The Academic Coordinator, Class Teacher, Subject Teacher and Exam Controller only see (`.view`). The coordinator's own class group waits for class groups (M3).
- **Demo data:**
  - **Sri Vidya Chennai:** LKG to Class 12, three streams, one shift, four houses, 14 classrooms, labs and a hall.
  - **Madurai:** LKG to Class 10 in morning and afternoon shifts.
  - **Bharathi:** none, so the browser journey adds its classes.
- **Not in part A:** sections and anything that uses these lists (parts B to D). The class teacher, subject teachers and batch members wait for staff and students (decision 85).
- **Tests (end of part A):** Pest 430 passed: 5 new, five permission lists updated, and the demo data test extended. One test used the Class Teacher as a role that grants nothing; it now uses the Librarian. Larastan and Pint are clean. ESLint is clean. Translations: 1,427 keys in en, ta and hi (Tamil and Hindi are drafts for a native reader). Initial JavaScript: 160.6 KB gzip. Playwright: 25 passed. New journey: Arun adds LKG to Class 10 at Bharathi, is told UKG cannot be archived while LKG is promoted to it, archives LKG and brings it back, and adds a house and a lab.

### Phase 1b M4 part F – the import and export engine (decision 84)
- **Package:** `maatwebsite/excel` ^4.0 (with PhpSpreadsheet 5), approved by the product owner and named in the specification.
- **What it is:** a platform engine in `app/Platform/Imports`. A module declares an importer in its provider (`Importers::define`); the importer belongs to the module and is refused where the module is off. The importer lists its columns and writes only how to check, save, spot a used record and undo one row. The engine does the rest: template, upload, mapping, dry run, preview, error file, live run, rollback and audit. Design: document 11, Section 6.
- **Steps:**
  1. Download the Excel template. It has the columns, the school's custom fields, an example row, and a sheet explaining each column.
  2. Upload an .xlsx or .csv file through the files engine (at most 5 MB and 10,000 rows).
  3. The file is read once, and a mapping of its headers to columns is proposed from what the school saved last time, or from the labels and aliases.
  4. Saving the mapping runs the dry run on the `imports` queue. It checks every row and writes nothing outside the batch.
  5. The preview shows counts, errors and warnings per row, control totals of money columns, and an error file of the rows to fix.
  6. The live run saves each good row in its own transaction, so one failure stops nothing else. Control totals must be confirmed first.
  7. The whole batch can be rolled back, unless a record it made has since been used.
- **Forgiving values:** "VI", "6", "Std VI" and "Class 6" are one class. Dates are read day first, including Excel serial numbers. Mobile numbers are cleaned to ten digits. Amounts are read as decimals, never floats. Yes and no are understood in English, Hindi and Tamil.
- **Exports:** a list goes to the browser as Excel or CSV, up to 1,000 rows. A list with personal data needs `data.export.personal`, which is never usable in a support session. Every export is audited with its filter and row count.
- **Permissions:** `imports.batch.run` (Principal, School Admin), plus each importer's own permission; and `data.export.personal` (Principal, School Admin; sensitive). Document 08 is updated.
- **Tables:** `import_batches`, `import_rows`, `import_mappings`. Batches and rows can never be deleted. Document 04 is updated: the planned `mode` and `error_file_id` columns are dropped, because a batch is dry-run before its live run and the error file is made on request.
- **Not built, on purpose:**
  - **Import screens:** they come with the first importer in Phase 2, when a browser journey can follow them. Until then no school has anything to import, so no screen and no switch exist (rule 2). The engine is tested through a test-only importer.
  - **Exports over 1,000 rows** (they will run on the queue and give a link that expires), **PDF exports**, and **the DataTable export button:** these come with `batch_runs` and the first list that exports.
  - **The school's full data export when it leaves:** planned separately.
- **Found on the way:** part C noted that a role given in the middle of a test session was not picked up by that session's later requests. The cause: the permission resolver and the active membership are kept for the life of the application, and inside one test the application is not rebuilt between requests. Real requests and jobs always start fresh, so this happens only in tests. Tests give roles before signing in, or set the membership as the middleware does.
- **Tests (end of part F):** Pest 425 passed: 9 new for the engine and exports, and four permission lists now include the two new permissions. Larastan and Pint are clean. No web-app screen or translation changed, so the frontend checks and the 24 Playwright journeys were not run again.

### Phase 1b M4 part D – the setup wizard (decision 82)
- **Settings → Set up your school** shows the setup items of the go-live checklist as three steps: **profile and branding** (C1), **legal entities and bank accounts** (C2) and **academic year** (C3). Each step lists what is required and what is recommended, worked out on the server from the school's own data, and opens its settings page; that page offers **Back to setup**.
- **Required:** for the profile, the board, the address with town, state and PIN code, a phone number and the logo (letterhead, signature and stamp recommended); for legal entities, the go-live check of decision 79 passing; for the academic year, a current year (terms recommended).
- **Mark step done** is enabled once the required parts are in. It moves the school's own implementation item forward through `ImplementationTracker::markFromSetup()`: C1 and C2 to done, C3 to **in progress** (working days and holidays, also part of C3, come with the school calendar in Phase 2). Only forward: an item done or marked not needed in the console is left alone, and owner, due date and notes are never touched. Audited as `implementation.updated`, under the person who pressed. Opening the wizard writes nothing.
- **Who:** Principal and School Admin (`school.profile.edit`); the academic year step also needs `school.academic_year.manage`. The person who signs a school up holds both. Someone who cannot see legal entities is told the Group Admin adds them.
- **Not built:** the number series step (C6): no module defines a series until Phase 2, so it would have nothing to set; it is added with the first one. The school still does not see its whole implementation tracker, only these steps.
- **Changed:** decision 75 said only the console writes the tracker; decision 82 adds this one narrow way. CLAUDE.md and document 16 say so.
- Tests (end of part D): Pest 416 passed (5 new for the wizard). Larastan and Pint clean. ESLint clean; translations 1336 keys in en, ta and hi (Tamil and Hindi are drafts for a native reader). Initial JavaScript 156.4 KB gzip. Playwright: 24 passed (new journey: Arun marks Bharathi's academic year step, which goes in progress; sees that legal entities wait for the Group Admin; opens the profile from the wizard, adds the address and phone, comes back and marks the profile done).
- When the first optional module is built (Phase 2 or 3): give it a `module.php`, turn on the `modules` switch, and add the Settings → Modules browser journey.

### Phase 1b M4 part C – academic years and terms (decision 81)
- **Settings → Academic years** lists the school's years, newest first, each with its terms. Principal and School Admin add and change them (`school.academic_year.manage`); the Vice Principal, Academic Coordinator and Exam Controller only see them (`.view`); only the Principal closes a year (`.close`, the matrix's A).
- **A year** has a name (the screen suggests "2026-27" from the dates), start and end dates (at most 18 months apart) and terms. It moves only forward: **planned → active → closed**. Two years can be active at once (the old year finishing exams while the new year's fees are collected); exactly one active year is the **current year**. The first year activated becomes current; another active year can be made current; the current year cannot be closed.
- **Terms** lie inside their year and do not overlap; a year may have none. They are saved together with the year. Once the year is active, a term can be renamed, moved or added, but not removed; a closed year and its terms never change.
- **The database holds the same rules:** no two years of a school overlap and no two terms of a year overlap (exclusion constraints on date ranges, no extension needed), one current year per school, status only forward, nothing in a closed year changes, years are never deleted, terms only while the year is planned. Every change is audited (added, changed with the terms before and after, activated, made current, closed).
- **Demo data:** Sri Vidya Chennai has 2025-26 (closed), 2026-27 (current) and 2027-28 (planned); Madurai has 2026-27. Each year runs 1 June to 30 April in three terms, as Tamil Nadu matriculation schools do. Bharathi has none, so the browser journey adds its year.
- **Not built yet:** the year switcher and each person's choice of year (`TenantContext::academicYearId`): nothing reads a year until Phase 2, so the `academic_year` switch stays off (rule 2). The rollover wizard, calendar and holidays are Phase 2 M1. The go-live check for an active year with sections waits for sections.
- **Found on the way:** a role given to someone in the middle of a test session was not picked up by that session's later requests, while one given before signing in was. Real sign-ins always start fresh, so the new tests give roles before signing in; it was not investigated further.
- Tests (end of part C): Pest 411 passed (5 new for academic years, plus the demo data and four permission lists updated). Larastan and Pint clean. ESLint clean; translations 1295 keys in en, ta and hi (Tamil and Hindi are drafts for a native reader). Initial JavaScript 154.6 KB gzip. Playwright: 23 passed (new journey: Arun adds 2026-27 with three terms, is told the second term overlaps the first, fixes it, activates the year, and it becomes the current year).

### Phase 1b M5 – module switches (decision 80)
- **Why:** the product owner asked that most of a school's features be switched on and off from an admin setting, and not as patchwork. The plan engine (decision 73) decided correctly whether a feature was on, but enforced it by hand in four places; for a whole module that would leave the API open behind a hidden menu.
- **Decided (confirmed 05/12/2026):** everything optional starts off and the school chooses (setup wizard, later Settings → Modules), only among what its plan includes; Principal and School Admin hold the switch; core modules are School Setup, Students, Guardians, Staff and Reports; unfinished work involving money or a waiting person blocks switching off, everything else warns; Transport and Hostel require Fees, Library works with it, Fees stands on its own (the accounting posting service is always on; the Accounting module is the bookkeeper's screens). Design: document 11, Section 14; module table: document 05, Section 5.
- **Order:** M5 is built before M4 part C, so what school setup still adds is declared the new way.
- **Part E – the screen and the switch-off suite** (built).
  - **Settings → Modules** lists each module with its parts: on (since when), off, or not in the plan, with what it needs and works with. Principal and School Admin switch them; switching on offers what the module needs ("Hostel needs Fees. Switch them on too?"); switching off shows what stands in the way, refuses while anything blocks, and asks why. The menu and permissions refresh at once. Wording in English, Tamil and Hindi (Tamil and Hindi are drafts for a native reader, like the rest).
  - **Hidden for now** behind the `modules` switch in `config/features.php`: no optional module exists yet, so the page would be empty (rule 2). It is turned on with the first optional module, together with its browser journey.
  - **The switch-off suite** runs over every optional module in the registry: switched off, none of its permissions is held, every one of its routes answers `module_off`, nothing it defined in the engines can be used, and its scheduled work visits no school; switched on, all of it is back. It also checks that it actually looked at a permission, a route and scheduled work, and it was checked by hand that it fails when a route escapes the switch.
  - Tests (end of part E, the end of M5): Pest 406 passed (1 new: the suite). Larastan, Pint and ESLint clean. Translations: 1249 keys in en, ta and hi. Initial JavaScript 152.4 KB gzip. Playwright: 22 passed (no new journey: the screen is behind its switch).

- **Part D – switching off safely, and the API** (built).
  - **Before switching off,** the school sees what stands in the way: modules that are on and need this one, **blocks** (unfinished work: today, the module's approval requests still waiting; each module adds its own, such as payments not settled) and **warnings** (what will stop). Blocks must be cleared first, and each links to where to clear it; warnings are read and confirmed with a reason.
  - **Switching on** a module whose requirements are off is refused with the list of what it needs; asked again with "switch on those too", all are switched on together.
  - **API** for the coming screen and the setup wizard, at the school's own address only: list, review, switch on, switch off. New permissions `school.module.view` and `school.module.manage` for Principal and School Admin (document 08 updated).
  - **Fixed on the way:** the answer to "is this module on" was kept per process step and could carry a stale answer from one request to the next inside one test; it is now kept per tenant context, which every request and job starts afresh.
  - Tests (end of part D): Pest 405 passed (7 new; four existing tests list the two new permissions). Larastan and Pint clean. Translations 1224 keys (server wording in the three languages too). No screen changed.

- **Part C – background work and the rules** (built).
  - **Scheduled work:** a module declares work for every school through its provider (`everySchool`); the command visits only the schools that use the module.
  - **Jobs:** every job passes one check on the job bus when it runs. A job whose class is in a module that is off in its school is dropped and logged, not failed or retried. This also catches a job queued while the module was on that runs after it went off, and queued listeners.
  - **Listeners:** declared through the provider (`listen`) and not called where the module is off.
  - **Contracts between modules:** the owner declares the answer others get when it is off (for example, no dues); a module that requires the owner never sees it.
  - **Rules:** the architecture test refuses a module class that registers routes, listeners or scheduled work itself (checked by hand that it catches one). A second test refuses a module using another module its manifest does not name, or anything of it but its contracts and events. This is the module dependency check document 05 had been waiting for.
  - Tests (end of part C): Pest 398 passed (7 new). Larastan and Pint clean. No screen changed.

- **Part B – the engines' side** (built).
  - **Everything a module defines belongs to it** without the module saying so: its provider puts its declarations in `declarations()`, and whatever document type, message template, approval workflow, custom field entity, file category, number series or go-live check is defined there is recorded as the module's.
  - **Where the module is off,** none of these appears in Settings lists, an upload into its file categories is refused, and using one (issuing a document, sending a message, asking for approval, taking a number) is refused with 403 `module_off`. Console pages and commands outside a school see everything.
  - **Work already under way is frozen, not lost:** a message queued before the module went off is recorded as skipped (`module_off`, worded in the three languages); a waiting approval leaves the inboxes, is not escalated and cannot be decided until the module is back, then goes on as before. A go-live check of a module that is off is left off the checklist.
  - **An issued document** still shows its kind on the public verification page after its module went off.
  - **Fixed on the way:** a test that defined engine entries could leave them behind for later tests; the new tests take theirs out again.
  - Tests (end of part B): Pest 391 passed (7 new). Larastan and Pint clean. ESLint clean; translations 1224 keys in en, ta and hi; the web build passes its size check. The 22 Playwright journeys were not run again: the only screen change is one new skip-reason wording.

- **Part A – the registry and the two main gates** (built).
  - **A module is a declared thing.** Each folder under `app/Modules` has a `module.php` (key, core or optional, requires, works with). A folder without one, an unknown or circular requirement, or a core module requiring an optional one stops the application from starting.
  - **Each optional module is a plan flag** of the same key, off in every plan until the console includes it. A part of a module that a school may switch by itself is a flag marked `'school' => true`.
  - **The school's choice** is kept as on-periods (`school_feature_periods`): who switched it on and when, who switched it off, when and why. They cannot be deleted, and are the record charging by modules used will need.
  - **On means** built, in the plan, switched on by the school, and everything it requires on. `Modules::enabled()` is the one place that answers.
  - **Permission gate:** the permissions declared in a module's folder are left out while the module is off, so every `can:` route, policy, `me.permissions`, menu entry and button of it closes together, and the role editor does not offer them. Roles keep what they hold, so switching on brings everything back.
  - **Route gate:** a module's routes are loaded only through its provider and carry `module:<key>`; while off they answer 403 with the code `module_off`. This covers routes that have no permission.
  - **Switching:** on is refused when the plan does not include it or something it requires is off; off is refused while something that is on needs it. Both are audited.
  - **At an organization's own address** a module counts as on when any of its schools uses it.
  - **School Setup** is now declared as a core module; its routes moved from `routes/api.php` to `app/Modules/SchoolSetup/routes.php`. Nothing changes for its users.
  - **Not built yet:** the browser journey for Settings → Modules (with the first optional module). A public page of an optional module (no signed-in person) is treated as off until the first one exists.
  - **No optional module exists yet,** so nothing changes on screen. The tests use two test-only modules (`tests/Support/Modules`).
  - Tests (end of part A): Pest 384 passed (17 new: 11 for switching, 6 for the rules). Larastan and Pint clean. No screen or translation key for the web app changed, so the frontend checks and the 22 Playwright journeys were not run again.

### Phase 1b M4
- **Part B – legal entities and bank accounts** (decision 79).
  - **Settings → Legal entities** lists the trusts, societies and companies the organization's schools collect money for, each with its bank accounts. They belong to the organization, so every school of it sees the same list, at the organization's address or any school's.
  - **Who:** Chairman sees them (`school.legal_entity.view`); Group Admin adds and changes entities (`.manage`) and bank accounts (`school.bank_account.manage`, sensitive). School roles get nothing by default; seeing them can be given to a school role later (the Accountant, with fees).
  - **An entity** has a name, kind, PAN, TAN, GSTIN, registration number, address, accounting basis (accrual or cash, chosen with the auditor; it can still be changed until the accounting module locks it) and the date its books start. PAN, TAN, GSTIN and IFSC are checked: the GSTIN's check character, its state code, and that it contains the entity's PAN. A PAN left empty is taken from the GSTIN.
  - **A bank account** has the bank, branch, account number (typed twice), IFSC and type. Adding or changing one asks for the person's password again, and support staff signed in as someone cannot do it at all. The same account number cannot be added twice in an organization.
  - **Kept private:** PAN and account numbers are encrypted in the database. The screen and the audit log show only `XXXXX1234X` and `XXXX1234`; the full numbers never leave the server once saved.
  - **Never deleted:** an entity or account is marked inactive. An inactive entity takes no new account. The database refuses deletion.
  - **Number series** now have their database link to legal entities, ready for receipt series per entity.
  - **Console:** each school's checklist now shows **automatic go-live checks**. The first one: an active legal entity with an active bank account and an accounting basis. Modules add their own checks the same way.
  - **Demo data:** Sri Vidya's trust (with State Bank of India and Indian Bank accounts) and its transport company (no basis or account yet). Bharathi has none, so its checklist shows the check failing.
  - **Also changed:** the password re-check moved into one service (`PasswordConfirmation`) used by the account page, two-step sign-in and bank accounts. The sign-in rate limit (30 a minute per IP address) is now a setting; only the browser-test server raises it, because the whole suite signs in from one address and had reached 30 within a minute.
  - Not built: an IFSC lookup to fill in the bank and branch (it would be an outside service); linking each bank account to its ledger account (with the chart of accounts, Phase 4a); a school-level view for the Accountant (with fees).
  - Tests (end of part B): Pest 367 passed (6 new for legal entities and bank accounts, 1 for the demo data, plus permission lists updated). Larastan, Pint and ESLint clean. Translations: 1223 keys in en, ta and hi. Initial JavaScript 151.0 KB gzip. Playwright: 22 passed (new journey: Lakshmi sets the transport company's accounting basis, is refused with a wrong password, then adds its bank account and sees only the last four digits).
- **Part A – school profile and branding** (decision 78).
  - **Settings → School profile** (`school.profile.view`: Principal, Vice Principal, School Admin; `.edit`: Principal, School Admin). Fields: name and name in the local language, type of institution, medium, board, affiliation number, UDISE+ code, address, city, state, PIN code, phone, email. The school's web address is shown but cannot be changed here. Each save is audited with only the fields that changed.
  - **Board** is a fixed list (CBSE, CISCE, State Board, IB, Cambridge, Other), moved out of sign-ups so both use it. **States** are a new master table of the 36 states and union territories with their GST codes. Districts wait; city is free text.
  - **Branding:** logo, letterhead, signature and stamp, each uploaded through the file engine (PNG, JPEG or WebP, 2 MB; only a picture this person just uploaded for branding is accepted), and an accent colour. A colour too pale to read on white is refused (contrast below 4.5:1).
  - **Where it shows:** the menu shows the logo and uses the colour for the selected item; the sign-in page at the school's address shows the logo and colour once the logo is scanned clean (`GET /workspace`). Every document template can now use `school.board`, `school.city`, `school.state` and `{{ school.logo|image }}` (also letterhead, signature, stamp).
  - **Sign-up approval** now copies the board, address, city, state and PIN code into the new school.
  - **Database guard:** the application role may now update only the profile and branding columns of `schools`; slug, status, organization and dates change only through the console.
  - **Browser tests:** the test server now runs queued jobs inside the request, so an uploaded file is scanned before the next step looks at it. This is the first journey that uploads.
  - Not built: the matriculation board label (waiting for the product owner); districts; the mobile app cannot read the school's logo yet (`GET /workspace` answers by address, and the app is on `app.{base}`); the data-protection contact (checklist A5) comes with the settings pages (part E).
  - Tests (end of part A): Pest 360 passed (8 new for the profile, plus permission lists and the sign-up approval test updated). Larastan, Pint and ESLint clean. Translations: 1157 keys in en, ta and hi. Initial JavaScript 148.0 KB gzip. Playwright: 21 passed (new journey: Arun fills in the profile, uploads a logo, is refused a pale colour, picks a dark green, sees the logo and colour in the menu, and sees the logo on the sign-in page after signing out).

### Phase 1b M3
- **Part F – platform dashboard** (decision 77).
  - **The console's home page** now opens on the platform's figures, above the links. Each card leads to its page, and each section shows only to someone who may open that page:
    - organizations in use and schools live or being set up;
    - paying organizations, those on trial and in grace;
    - yearly revenue, with a monthly figure;
    - organizations lost in 90 days (paid ones, and trials not taken up, counted separately);
    - sign-ups waiting;
    - schools being set up, with their blocking and overdue checklist items;
    - support sessions running;
    - the subscriptions ending soon;
    - messages per channel this month and last.
  - **Revenue** adds the agreed prices of active and grace subscriptions on per-year plans. Per-student subscriptions are counted separately, not valued: there are no students yet to multiply by.
  - **Messages** are counted each night at 00:15 IST by `usage:summarise` into `platform_usage_days`, so the dashboard never reads the large `messages` table. It shows this month up to yesterday. A new index on `messages (created_at)` keeps the nightly count quick.
  - Not shown: total students (Phase 2) and SaaS invoices and payments (in no phase yet). The usage figures sit under `platform.subscription.view` until credit wallets get their own permission.
  - Tests (end of part F): Pest 352 passed (6 new). Larastan, Pint and ESLint clean. Translations: 1108 keys in en, ta and hi. Initial JavaScript 145.8 KB gzip (the dashboard loads only on the console). Playwright: 20 passed (the console journey now checks the dashboard and follows a card).
- **Part E – impersonation** (decision 76).
  - **Start:** on an organization's page, **Sign in as** next to each school (`platform.impersonation.start`: Super Admin, Platform Support; sensitive). The drawer lists the people who can enter that school (never platform staff, never oneself), asks for a reason of at least 10 characters and 15, 30 or 60 minutes, then opens the school's address in a new tab through a single-use link that lasts 60 seconds and works only from the same IP address. At most 20 starts an hour per staff member.
  - **During the session** the tab is signed in as the person, in that one membership. A banner says who is signed in for whom, the reason and the minutes left, with **End session**, which goes back to the console. The person sees a device named "Vidyamesh support: name" among their devices. Every audit entry made in the session names both the person and the staff member.
  - **Refused during a session, on the server:** password and two-step sign-in changes, device sign-outs, switching school, approving and rejecting, and sensitive custom fields. A permission marked `'impersonation' => false` in a `permissions.php` is not held during a session; none exists yet, and the money, export and identifier permissions of later modules are to use it. The account page hides the person's sign-in settings.
  - **Ending:** End session, signing out, **End now** in the console, or the time running out. The next request after that signs the tab out.
  - **Record:** `impersonations` (school-level table, read-only for the application role, written only by `Identity/Store/Impersonations`). Start and end go to the platform audit log and the school's own. The console's **Support sessions** lists the latest 50; the school's **Support sessions** (`access.impersonation.view`: School Admin, Principal) lists its own, with who, as whom, why, when and how it ended.
  - Not built: the mobile app cannot be impersonated (web only). There is no way yet to require a support ticket number, and the school is not sent a message when a session starts; its list and audit log are the record.
  - Tests (end of part E): Pest 346 passed (9 new for support sessions, plus permission lists updated). Larastan, Pint and ESLint clean. Translations: 1068 keys in en, ta and hi. Initial JavaScript 143.2 KB gzip. Playwright: 20 passed (a new journey: Meena signs in as Priya at Chennai, sees the banner, finds her sign-in settings hidden, sees the session in the school's list, ends it and lands on the console's list).
- **Part D – implementation tracker** (decision 75).
  - **The checklist is document 16, Section 2:** 52 items in sections A to H, each with its number, who does it (school, Vidyamesh, both) and whether it blocks go-live (yes, no, recommended, or one area such as fees, SMS or online payments). Declared in `app/Platform/Console/Implementation/checklist.php`.
  - **Rows per school** in `implementation_items` (school-level tenant table; the application role can read it, only the console writes it). `ProvisionSchool` creates them with every new school: sign-up approval, a school added in the console, demo data. Opening a school's tracker adds any missing rows, for schools made earlier. Approving a sign-up marks A1 to A3 done.
  - **Console → Implementation** (`platform.implementation.view`: Super Admin, Support, Finance; `.manage`: Super Admin, Support) lists the schools not yet live (or all open schools) with progress, items still blocking go-live, overdue items and the next due date. Each school's page shows the items by section with status, the Vidyamesh person responsible, due date (overdue in red), the date done and notes, edited one at a time in a drawer. Each organization's schools link to their checklist. Every change is audited (`implementation.updated`).
  - **Also done:** a QR code on the two-step sign-in setup screen, next to the typed key.
  - Not built: the automatic go-live checks (document 16, Section 3) each read a module that does not exist yet and come with it; H2 is marked by hand until then. Schools do not see their own checklist yet; channel partners see nothing until referrals exist. No reminders are sent for due or overdue items; the list's counts are the signal.
  - Tests (end of part D): Pest 337 passed (7 new for the tracker, plus checks added to the approval test and the catalogue test). Larastan, Pint and ESLint clean. Translations: 1030 keys in en, ta and hi. Initial JavaScript 140.9 KB gzip (the checklist's labels in three languages add about 6 KB). Playwright: 19 passed, twice in a row (the sign-up journey now opens the new school's checklist, sees A1 to A3 done and updates an item).
- **Part C – sign-up, verification and approval** (decision 74).
  - **Public form** at `app.{base}/sign-up`, in en, ta and hi: trust or society (name, type), school (name, board, affiliation or recognition number, UDISE+ code, address, PIN code), the address it wants, the contact person (name, role, mobile, email) and a plan on sale or "not decided". A hidden field catches bots; five new sign-ups an hour per IP address. A second sign-up from an email with an open one re-sends the link instead, and the reply is the same either way.
  - **Verification:** the form emails a private link (`/sign-up/{id}#key`; the key is stored hashed, sent in a header, and taken out of the address bar). Opening it proves the email. There the applicant confirms the mobile number with a six-digit text code (the sign-in code service, with sign-up codes kept apart and worded for sign-up), uploads the three documents (PDF, JPEG or PNG, 5 MB; a new file replaces the old one, which is kept), can correct the details, and sends the sign-up for review. The wished address is checked when the form is sent and again on sending for review.
  - **Documents** are stored through new `FileStorage` methods for files that belong to no school (`platform/signups/{id}/…`), checked on confirm like every upload (real type, size), scanned by a platform-scope job, with rows in the private `signup_documents` table. Staff open only clean ones.
  - **Console → Sign-ups** (`platform.signup.view`: Super Admin, Support; `.approve`: Super Admin), opening on the ones waiting, oldest first, with a count. The detail shows the details, which checks are done, and the documents (replaced ones marked). Super Admin can:
    - **Approve:** choose the plan (default: the applicant's) and the two addresses. In one transaction this creates the organization (active), its host and the school (setup), then starts the trial. It finds the contact person by email or mobile or creates them, as Group Admin of the organization and School Admin of the school. A welcome email (or text, without an email) goes to the school's address. It has a link to choose a password, valid 72 hours, or a plain sign-in link for someone who already has a password. The reset-password page reads "Choose your password" for it.
    - **Ask for changes** with a note: emailed with a fresh link; the applicant corrects and sends again (a changed mobile number must be confirmed again).
    - **Reject** with a reason: emailed; the sign-up is closed.
    - Every step is audited (the applicant's in the platform log with no person).
  - **Housekeeping:** `signups:prune` (daily 03:00) deletes sign-ups whose email was never confirmed after 7 days, and drafts never sent after 60, with their documents. Sent, approved and rejected ones are kept.
  - **Also done:** `domains:check` (hourly) re-checks custom domains added in the last 7 days, promised in part A. The notification bell no longer shows on the console, where it caused a server error on every page; the console has no in-app notifications.
  - Not built: acceptance of the terms of service and the DPA (checklist A4) waits for their texts (open decision 21); channel partner referrals; no message to staff when a sign-up arrives (the console list and its count are the signal). Server emails are in English only, like the other server messages.
  - Tests (end of part C): Pest 330 passed (12 new for sign-ups and the domain check). Larastan, Pint and ESLint clean. Translations: 915 keys in en, ta and hi. Initial JavaScript 134.4 KB gzip. Playwright: 19 passed, three runs in a row (new journey: a school signs up on the public form, confirms its mobile, uploads its documents and sends the sign-up; the super admin approves it; the new administrator chooses a password from the welcome email and signs in). Screens checked in screenshots: the form, the page behind the link, the console list, the detail and the approve drawer.
- **Part B – plans, features and subscriptions** (decision 73).
  - **Features are code, plans are data.** Each area declares the features it checks in a `plan_features.php` file; `access:sync` copies them into `features` and gives every plan a row with the default. Built now: limits `schools` and `storage_gb`, flags `custom_domains`, `whatsapp` and `voice`.
  - **Console → Plans** (`platform.plan.view`: Super Admin, Support, Finance; `.manage`: Super Admin): name, code, price per student per year or per year, trial days, sample and on-sale marks, and each feature's value. A plan that has been used can only be retired, not deleted. Every change is audited with old and new values.
  - **Subscription on the organization page** (`platform.subscription.view`: all three; `.manage`: Super Admin and Finance): start (trial or paid until a date, price defaulting to the plan's), change plan or price (applies at once), lengthen a trial, renew or record payment, cancel. Each needs a reason and is audited. A feature table shows the plan's value, anything set differently for the organization or a school (with the reason), the value in force and use against each limit, with **Set differently** and **Back to the plan**.
  - **New organizations** start on a trial of the plan chosen in the create form. The organizations list has a Plan column; organizations made before plans say "No plan" and are not limited.
  - **Trial, grace and suspension:** `subscriptions:advance` (daily, 00:30 IST) moves an ended trial or paid period to 15 days of grace (organization status grace), then to expired (organization suspended, read-only). Renewing brings it back to active. A status set by hand for another reason is left alone. Changes made by the command are audited with the reason and no person.
  - **Enforced on the server:** adding a school above the school limit (console), an upload that would take the organization past its storage (all schools counted; issued documents never refused), adding a custom domain where the plan or an override does not allow it, and WhatsApp or voice in the messaging pipeline (skipped as `not_in_plan`, then the next channel).
  - **School side:** plan flags appear in `/me` features (a build switch and the plan must both allow a feature). Every screen shows a read-only notice while the workspace is suspended. Chairman and Group Admin (`billing.subscription.view`, organization level) get a **Subscription** page (plan, price, dates, what is included, use) and, in grace, a notice with the date the workspace becomes read-only.
  - Subscriptions and overrides can be read by the application role but not changed (a catalogue test checks it). Demo data: three sample plans; Sri Vidya on Standard paid until 31/03/2028, Bharathi on a Basic trial.
  - Not built (needs the product owner): real plans and prices; proration, renewal invoices and payments, which belong to SaaS billing and are not yet in any phase of `docs/PLAN.md`; message prices per plan (still `config/messaging.php`). No message is sent to admins when grace starts; the notice on screen is the warning.
  - Tests (end of part B): Pest 318 passed (15 new for plans and subscriptions, 1 for WhatsApp not in the plan, 1 catalogue check). Larastan, Pint and ESLint clean. Translations: 767 keys in en, ta and hi. Initial JavaScript 127.0 KB gzip. Playwright: 18 passed, three runs in a row (the console journey now chooses a trial plan, records a payment, switches WhatsApp off for the organization and changes a plan's price; new journeys: the Group Admin's subscription page, and a School Admin who does not see it). Screens checked in screenshots: Plans list, plan drawer, organization page with the subscription section, the override dialog, the Group Admin's subscription page.
- **Part A – organizations, schools and domains** (decision 72). The console is part of the same app on the `admin` host, under **Organizations** in the menu. Permissions `platform.organization.view` (Super Admin, Platform Support, Platform Finance) and `platform.organization.manage` (Super Admin). Code in `app/Platform/Console` (controllers under `Console/Http`); every read and write goes through the `platform` connection.
  - A list with search (organization or school name or address) and status filter; a new organization is created with its first school in one step (billing name, GSTIN, billing address; school affiliation number and UDISE code).
  - Organization details and billing can be changed; schools can be added and changed.
  - A status change (active, grace, suspended, back to pending) needs a reason, which goes to the platform audit log. Suspending makes the schools read-only, as before.
  - Custom domains: added per school, then verified by a CNAME to `domains.{base}` or a TXT record `_vidyamesh.{host}` holding a token, checked when staff press **Check now** (`DnsLookup`; tests use `FakeDns`). A verified domain can become the main address (used for verification links). Custom domains that are not the main address can be removed; platform addresses cannot.
  - Every change is audited (`organization.*`, `school.*`, `domain.*`).

### Phase 1b M2 so far
- **Messaging pipeline** (decisions 65, 66): tables `message_templates`, `message_batches`, `messages` and `notifications` (both partitioned by month), `notification_preferences`, `credit_wallets` and `credit_transactions` (append-only). The last two use a new table kind, `OrganizationOrSchool`: a school sees its own rows and its trust's. Modules declare messages in code with default wording in en, ta and hi. A send makes one batch and one queued job per person, on the `messaging` queue (`critical` for urgent ones). For each person, in order:
  - duplicate check (10 minutes)
  - their language
  - in-app at once
  - quiet hours (21:00–07:00 IST unless they chose otherwise)
  - opt-outs (never for transactional messages)
  - the category's channels in turn until one is accepted; an emergency goes to all at once
- SMS, WhatsApp and calls are charged to credit before the provider gets them and refunded if it refuses. The school's credit is used first, then the trust's. Without credit, or without the school's approved DLT or WhatsApp template, the channel is skipped and the reason logged. Wallet holders hear once a day when credit runs out. A wrong number moves to the next channel at once and raises `AddressReportedInvalid`; a missing delivery report does so after the channel's wait (`messaging:check-receipts`, every minute). SMS, WhatsApp and voice have only the fake driver, which is refused in production. Credit is added with `messaging:topup`, a console action on the platform connection.
- Approvals now send messages: waiting (to approvers and their stand-ins), approved, rejected, expired (to the requester), and "nobody can approve" (to holders of `approvals.workflow.edit`). This replaces the log warning.
- Sign-in codes and reset texts go through the SMS channel driver, but not the school pipeline and not to a wallet (decision 66). `DirectIdentityNotifier` is removed.
- API: the bell (`/notifications`, unread count, mark read, mark all read), `/me/notification-preferences`, and under `/messaging` the log (`messaging.log.view`; numbers and emails shown in part), wallets and their history (`messaging.wallet.view`) and wording per channel and language (`messaging.template.view` / `.edit`). Wording may use only the message's own placeholders, each change is a new version, and changes are audited.
- Screens: the **bell** in the top bar (polls every minute while the page is visible; real-time comes in part B). **Messages to you** on the account page. A **Messages** page with three tabs: sent messages, wording, credit. The `notifications` flag is now on.
- Tests (end of part A):
  - Pest: 280 passed (11 for the pipeline, 7 for the messaging API)
  - Larastan, Pint and ESLint clean
  - Translations: 499 keys in en, ta and hi
  - Build passes; initial JavaScript 114.3 KB gzip
  - Playwright: 14 passed (2 new: changing a message's Tamil wording; message choices and the bell)
- **Push** (decision 67): an FCM HTTP v1 driver without a library. The service account key signs a JWT with `openssl`, and the access token is cached for 55 minutes. Push goes with every in-app message, in its wording, to each signed-in device with a token; quiet hours hold it. The app sends its token with `PUT /api/v1/auth/devices/current/push-token`. A new `push_token_hash` column (tokens are encrypted) lets a token move to the device that sent it last, so a shared phone stops getting the previous person's messages. Signing a device out clears its token, and so does FCM reporting it unregistered. The default driver stays `fake` until a Firebase project exists; no app sends tokens yet (the Capacitor apps come in Phase 3a).
- **Live updates** (decision 68): `laravel/reverb`, with `laravel-echo` and `pusher-js` in the browser. A new bell message is broadcast at once, carrying only its ID, on `school.{school}.user.{user}` (public IDs). Only that person, signed in at that school, may subscribe (`/api/v1/broadcasting/auth`). `GET /api/v1/realtime` tells the screen where to connect, or null without Reverb. The browser client loads only when Reverb is on, in its own chunks (26 KB gzip), so the initial bundle is unchanged. The bell polls every five minutes with a socket and every minute without. Checked by hand with Reverb running: a message sent from the server appeared in the open bell from the socket event, before the next poll.
- Tests (end of part B):
  - Pest: 286 passed (6 for push and live updates)
  - Larastan, Pint and ESLint clean
  - Initial JavaScript 114.6 KB gzip
  - Playwright: 14 passed, three runs in a row
  - `composer audit` and `npm audit`: no advisories
- **Document templates** (decisions 69–71): `twig/twig` (sandbox) and `chillerlan/php-qrcode` added; Gotenberg pinned to 8.40.0 with JavaScript off and Chromium allowed to read only its own temporary files, so a template cannot load anything from outside or from the internal network. Modules declare document types in code (`DocumentTypes::define`): the fields they provide with sample values, default templates per language, who may see and issue them, the paper, and whether the PDF is kept. Tables `document_templates` (one row per published version; the database refuses changes except which version is active) and `generated_documents` (only the file and the cancel columns can change; nothing is deleted).
  - Templates run in Twig's sandbox: `if`, `for`, `set`, listed filters, no functions or methods, everything escaped. Filters: `inr` (₹ with Indian grouping), `words` (Indian system, English and Hindi), `date` (DD/MM/YYYY, IST), `mask_aadhaar`, `qr` (SVG inside the page) and `image` (a clean picture of this school's, inside the page).
  - Every template also gets `school.*` and `document.*` (number, date, verification code and address). `Documents::generate()` takes the data, the number and the holder's name, fills the school's active template or the default, has Gotenberg draw it and keeps the PDF as a server-stored file (category `documents.issued`, which browsers may not upload to). Types that keep no file are drawn again from the same template version and saved data.
  - Publishing checks the template by drawing it with the sample data; a mistake comes back with its line. Preview gives a PDF without saving anything. Going back to the default keeps the school's versions. All audited.
  - API: `/document-templates` (list, show, preview, publish, reset; `documents.template.view` / `.edit`, Principal VE, Vice Principal V, School Admin VE per document 08), `/documents/{id}` and `/{id}/pdf` (the type's view permission) and `/{id}/cancel` (its issue permission, reason required). Public `GET /api/v1/verify/{code}` on the school's address (20 a minute per address) says genuine or cancelled with only what is printed on the paper; another school's address and the app's address know nothing of it.
  - Screens: the public **Check a document** page at `/verify/{code}` (works now), and **Settings → Document templates** with an editor (fields with samples, filters, preview in the page, publish, history, go back to the default), behind the new `documents` flag (off) until the first module issues a document.
  - Checked by hand: a Hindi fee certificate issued from the server and drawn by Gotenberg (conjuncts such as क्रमांक and प्राप्त, ₹ grouping, masked Aadhaar and the QR code all correct); its QR address opened the check page, which said genuine; a Tamil layout made, previewed and published in the editor; a typo refused with its line. The temporary document type and its rows were removed afterwards.
- Tests (end of part C):
  - Pest: 296 passed (10 for documents, with the real Gotenberg: a Hindi PDF whose Devanagari letters are checked in its embedded font, cancel and check, drawing again from a version, versions, permissions, refused uploads, inline pictures across schools). The tests found that amounts with paise failed in words; fixed.
  - Larastan, Pint and ESLint clean; translations: 561 keys in en, ta and hi
  - Initial JavaScript 118.6 KB gzip
  - Playwright: 15 passed (1 new: the check page with an unknown code, and in Hindi)
  - `composer audit` and `npm audit`: no advisories

### Phase 1b M1 so far
- **Audit log** (decision 57): `audit_logs` partitioned by month, append-only even for the platform role. Each entry holds the person, anyone impersonating them, IP, request ID, what changed (old and new values of changed fields only; sensitive values written as `[hidden]`), and an optional reason (`AuditLogger::because()`). An `Auditable` trait for models; role changes, role deletion and changes to a member's roles are logged. API `GET /api/v1/audit-logs` (filters: person, action, record, dates in IST) under `audit.log.view`, and an **Audit log** screen with a details drawer.
- **Number sequences** (decisions 55, 56): `Sequences::next($key, entity:, period:)` takes a number under a row lock in the caller's transaction (no duplicates; a rollback gives it back). Formats per school with `{period}` and `{year}`; reset never, yearly (IST) or per period. Counters only move forward (database trigger) and are never deleted. API `GET /api/v1/number-series`, `PUT /{key}`, `PUT /{key}/periods/{period}` under `sequences.series.view` / `.edit`; changes are audited. No screen until a module declares a series.
- **File storage** (decisions 58–61): SeaweedFS in `compose.yaml` as the local S3 store; `league/flysystem-aws-s3-v3` added. Browser uploads straight to the private bucket with a 15-minute signed URL, then confirms; the server checks the stored bytes (real size, type from content, extension, SHA-256) and removes files that break their category's rules. Paths are `org/{org}/school/{school}/…` from the context. Virus scan job (ClamAV over INSTREAM; `skip` only locally and in tests): until clean only the uploader can open a file, infected files are removed and audited. WebP thumbnails without camera location data. Downloads are 5-minute signed URLs after the owning record's `view` policy. Storage counted per school and organization. `files:prune` and `files:prepare-bucket` commands. No screen yet: the first upload screen is the school logo in the setup wizard (M4).
- **Approval workflow engine** (decisions 62, 63): `brick/money` added. Tables `approval_workflows`, `approval_steps`, `approval_requests`, `approval_actions` (append-only) and `approval_delegations`, all through `tenantTable`. Modules define workflows in code (steps by role template, with amount thresholds); each school can change steps, thresholds and escalation (`/api/v1/approval-workflows`, under `approvals.workflow.view` / `.edit`, audited). A request keeps a copy of its steps; it runs step by step to approved, rejected (comment required), withdrawn by the requester, or expired when the record changed while it waited. Nobody approves their own request; stand-ins by date act on someone's behalf; overdue steps escalate hourly (`approvals:escalate`); a step nobody can take goes to the Principal. One pending request per record and workflow (database index). Every decision is audited. **My approvals** screen: waiting for me, I asked, I decided; a drawer with what will happen, history and the decision; stand-in form. Behind the `approvals` flag (off) until the first module defines a workflow. Reminders wait for messaging (M2).
- **Custom fields** (decision 64): `custom_field_definitions` per school (archived, never deleted). Modules register entities with `CustomFields::entity(...)`; the `HasCustomFields` trait checks values against the definitions on every save (eight types; numbers as decimal strings; choices kept in listed order; files must be the person's own upload in the entity's category and are attached on save). Required fields bind new records and stop clearing, but do not block older records. Key, type and used choices are fixed once records hold values. Archived fields keep their values even when a form leaves them out; sensitive values are hidden from people without the entity's sensitive permission, kept when such a person saves, and written to the audit log as `[hidden]`, field by field. At most 50 active fields per entity. API `/api/v1/custom-fields` (`custom_fields.field.view` / `.manage`); **Settings → Custom fields** screen (add, change, order, remove, bring back) and a `CustomFieldInputs` form component in the gallery. Behind the `custom_fields` flag (off) until students arrive in Phase 2. List columns, filters, imports, exports and merge fields come with those engines.
- Found and fixed: the `partitions:ensure` command was referred to but never existed; added and scheduled (decision 61). SeaweedFS ignores the signed type and length of an upload URL, so the server's own checks are what enforce them.
- Tests (end of M1): Pest 262 passed (8 for custom fields, 14 for approvals, 14 for files, 11 for number sequences, 12 for the audit log); Larastan, Pint, ESLint clean; translations 410 keys in en, ta and hi; build passes, initial JavaScript 109.4 KB gzip; Playwright 12 passed. Both new screens were checked by hand with temporary demo code (since removed): approvals (asking, deciding at two steps, a rejection without a comment refused, amounts in rupees) and custom fields (adding a choice field with a Tamil label, key and type locked once a record held a value, a used choice refused, removing and showing removed fields, the form component in the gallery).

## Done
- **Phase 0** approved on 05/12/2026, merged to `main`, tagged `phase-0-approved`.
- **Phase 1a** approved on 05/12/2026, merged to `main`, tagged `phase-1a-approved`.
- **Phase 1a M1:** one Laravel 13 project with the Vue 3 app in `resources/js`; local services in Docker; health endpoint and status page; Pint, Larastan, Pest, ESLint, bundle-size budget; CI workflow; Sentry installed (off).
- **Phase 1a M2 – tenancy core:**
  - Three database roles and one connection each: `tenant` (cannot bypass row-level security), `platform` (console and identity store only), `owner` (migrations only)
  - `organizations`, `schools`, `domains`, `access_scopes` tables; forced row-level security on every tenant table
  - Tenant context from the request host; carried into queued jobs; tenant-prefixed cache
  - Organization lifecycle: pending and deleted are hidden, suspended is read-only
- **Phase 1a M3 – identity and login:**
  - Global `users` (the application role sees only public columns of people in its organization), `memberships`, `user_devices`, `personal_access_tokens`, and `login_events` (partitioned by month, cannot be changed or deleted)
  - Password sign-in (Argon2id, common-password and personal-detail checks), lockout after 5 failures for 15 minutes with an email to the person, password reset by link
  - One-time code sign-in by SMS with every limit from document 07: per number, per IP, per school per day, resend wait, attempts per code
  - Two-step sign-in (TOTP) with recovery codes and replay protection; required for the platform team
  - Membership check on every request, idle timeouts (staff 2 hours, parents 30 days), device list with sign-out per device or all others
  - Same-address switcher and cross-address handoff (single-use ticket, 30 seconds, bound to host and IP)
  - Mobile API: token per device, 90 days, renewed on use, school chosen with `X-School`
  - Web screens: sign-in (password, one-time code, two-step), forgot and reset password, handoff landing, and a plain home page (memberships, switcher, two-step setup, devices, sign out) until the M5 shell replaces it (decision 42)
  - Demo seeder: two trusts, three schools, five people (README)

- **Phase 1a M4 – roles and permissions:**
  - Own tables `permissions`, `roles`, `role_permissions`, `role_assignments` under row-level security (decision 43); roles held through memberships (decision 44)
  - Permission registry from `permissions.php` files; `php artisan access:sync` keeps the catalogue and every scope's default roles in step with the code
  - All 30 default roles from the specification; each new school, organization and the platform get their own copies; unedited copies follow template changes
  - Resolver: in a school, the active membership's roles plus the person's organization roles; on the admin host, platform roles. A teacher acting as a parent gets only parent permissions
  - Schools can require two-step sign-in per role
  - API to list permissions, create, change and delete roles, and set each member's roles. Nobody grants what they do not hold; no change may remove the last role manager (decision 46)
  - Policy base class, `Gate` answering permission names, `v-can`, permission route guards, a "no access" page, and a plain Roles screen (roles and people)

- **Phase 1a M5 – app shell and component library:**
  - Theme from the brand tokens; Inter, Noto Sans Tamil and Noto Sans Devanagari self-hosted (decision 49). Status colours use darker shades where white text sits on them, for contrast (decision 54)
  - Shell: sidebar (collapsible; a drawer on phones with focus kept inside and Escape to close), top bar with breadcrumbs, a school and role switcher (in place on the same address, handoff to another), and a profile menu with the account page, language and sign-out. Skip link. The menu is built from route meta and permissions, so each module adds its own entries
  - Search, notifications, approvals and the year switcher are feature flags (`config/features.php`), all off, sent to the screen in `/me` as `features`; nothing is shown for them (decision 52)
  - Components: DataTable (server-side pages and sort, search slot, column chooser remembered per browser, row selection with bulk actions, export event), pagination, dropdown, modal, drawer, tabs, page header, stat card, chart wrapper (ApexCharts loaded only when a chart is shown, with the figures also as a table; decision 50), loading, empty, error and no-access states, confirm dialog, toasts, text, select, date (DD/MM/YYYY; decision 51), INR (decimal string, never a float) and file upload fields, form error summary, icons; formatters for INR with lakh grouping, dates and IST times
  - Gallery of every component with how to use it, at `/dev/components`, on a developer's machine only
  - Pages moved into the shell: Home (where your role can go; no figures), Your account (details, two-step sign-in, devices; replaces the interim home page of decision 42), Roles and access (people in a DataTable with search and sort, roles given in a drawer, confirmations in the app's own dialog)
  - Members API: `search`, `sort=name|-name`, `per_page=25|50|100`
  - API client: a request ID on every call, two retries of reads after a dropped connection or a 502/503/504, sign-in page when the session ends, a message with a short reference when the server fails. The server takes or makes `X-Request-Id`, puts it on every log line and returns it
  - English, Tamil and Hindi have the same 218 keys; `npm run i18n:check` (in CI) also fails on a key the code uses that English lacks
  - Playwright (decision 53): 10 journeys against a separate `vidyamesh_e2e` database, reset each run; added to CI

## Test results (05/12/2026, local, M3 part B)
- Pest: 318 passed (2370 assertions). Larastan level 8: no errors. Pint: passed. ESLint: no errors. Translations: 767 keys, same in en, ta and hi. Initial JavaScript 127.0 KB gzip (budget 250 KB).
- Playwright: 18 passed, three runs in a row.

## Test results (05/12/2026, local, M3 part A)
- Pest: 301 passed (2155 assertions). Larastan level 8: no errors. Pint: passed. ESLint: no errors. Translations: 657 keys, same in en, ta and hi. Initial JavaScript 122.4 KB gzip (budget 250 KB).
- Playwright: 16 passed, including a new console journey (Meena signs in with two-step, adds an organization with its school, adds a custom domain whose DNS is not there, removes it, and suspends the organization with a reason).

## Earlier test results (05/12/2026, local)
- Pest: 202 passed (885 assertions), of which 71 are isolation and architecture tests. Larastan level 8: no errors. Pint: passed. ESLint: no errors. Translations: 218 keys, same in en, ta and hi. Initial JavaScript 101.5 KB gzip (budget 250 KB). `composer audit` and `npm audit`: no advisories.
- Playwright: 10 passed, three runs in a row (password sign-in, wrong password, parent one-time code, return to the page asked for, sign-out, two-step setup then sign-in with a recovery code, switcher handoff Chennai to Madurai with the roles page refused there, finding a person and changing their roles, phone drawer, Tamil).
- Checked by hand in a browser: the shell at desktop and phone widths, the People table and drawer, the gallery, the account page, and the screen in Tamil.

### M4 results (for reference)
- Pest: 191 passed (853 assertions) at the end of M4.
- Checked by hand in a browser with the demo data:
  - Priya (School Admin) opens **Manage roles**, sees Chennai's 24 roles and the trust's 2, gives Divya the Vice Principal role, and is refused when she tries to remove her own School Admin role as the last role manager
  - Divya (Vice Principal) sees the roles but gets no **New role** or **Edit** buttons
- M3 checks by hand (sign-in by password and code, handoff, reset, two-step) were repeated for sign-in only.

## What building M5 found
- Searching people by name failed with a permission error: `whereHas` selects every column of `users`, and the application role may read only the public ones. The search now selects only IDs; a test covers it, and another checks that `%` and `_` are searched as plain characters.
- The first e2e log path was relative, and `php artisan serve` runs from `public/`, so the log (with sign-in codes) was written where the web server could serve it. Deleted at once and made absolute; it never left this machine.
- Long Tamil menu labels were cut off, and an icon shrank beside wrapped text. Fixed.
- The toast library's own green made white text hard to read (2.5:1). Brand shades now give 6:1 or more.
- The full PHP test run now needs more than PHP's default 128 MB (about 250 MB at peak); `phpunit.xml` sets 512 MB.

## What building M4 found
- The application role could write the `migrations` table. Found by a new catalogue test that checks every table the application role can write; closed (decision 48).
- `spatie/laravel-permission` would have cached one school's custom roles under a global key that other schools read. Replaced by our own tables (decision 43).
- A role saved through the API came back without its level, because the database fills it; the action now reloads the row.

## What building M3 found
- Organization administrators were invisible to their own schools: the `users` policy reads memberships, and the memberships policy hid organization-level rows from school scope. Fixed by widening the memberships read policy; a test covers it.
- Session tests had been passing on leftover state: the JSON test client sends no cookies unless asked. The `Browser` test helper now keeps a real cookie jar, and several tests were corrected.
- The password strength rule missed single words of the person's name. Fixed.
- The sign-in reply listed only memberships at the current address while `GET /me` listed all of them, so the school switcher was empty right after signing in. Both now return the same; a test compares them.
- The home page threw an error for a moment during sign-out. Fixed.
- With no SMS provider, sign-in codes were written to the log whenever debug mode was on, which can be left on by mistake on a server. Now only in the `local` environment.

## Next
1. The current list is under **Where to pick up** at the top of this file.
2. After the product owner's two decisions: M2 part D2 (full Aadhaar number, closure messages to guardians), then part E (search, bulk update, export, corrections through approval), then the M2 exit check and a stop for review.
3. For the product owner: the texts of the terms of service and the Data Processing Agreement, so the sign-up can record their acceptance (checklist A4).
4. For the product owner: SaaS billing (GST invoices, payments, proration, dunning) is in the specification (Section 7A) but in no phase of `docs/PLAN.md`; it needs a place before the first paying school.

Phase 1b is being committed straight to `main`, not to a `phase-1b/platform` branch as the branching rule in docs/PLAN.md asks. To settle at the Phase 1b review: keep it that way (and change the rule), or move the work to a branch.

## Waiting on the product owner
- Hosting provider (decided after the system runs locally; decision 28). Until then there is no deployed server, deploy pipeline, or backup drill. The product owner asked about Hostinger (05/12/2026): a Hostinger KVM VPS in India with 4 vCPU and 8 GB RAM fits the Lite profile; its shared and cloud hosting cannot run PostgreSQL, the workers or Docker.
- D-U-N-S number application (lead time for the app stores).
- Before the phases that need them: data protection lawyer (Phase 2), chartered accountant (Phase 4a), sample files from schools, native Tamil and Hindi reviewers.
- Deferred: accounting basis, messaging provider, pricing and plan limits.
- The board label for matriculation schools (decision 78); the list has CBSE, CISCE, State Board, IB, Cambridge and Other until then.
- Re-scaling the estimates in document 18 from Phase 1a's real effort; the progress figures (about 10 of 74+ developer-weeks) use the Phase 0 estimates.

## Known gaps

### Found while bringing the documents up to date (05/12/2026)
Code and decisions disagree, or a planned control is missing. None is fixed yet; each needs a decision or a small change.
- Quiet hours: the code lets both `High` and `Emergency` messages through (`Priority::ignoresQuietHours()`); CLAUDE.md says only `Emergency`, decision 65 says "urgent".
- Opt-outs: decision 65 says only promotional messages can be switched off; the code (`MessageCategory::canOptOut()`) also allows service messages, as CLAUDE.md says.
- Push data carries the record's internal ID (`about_id`), not its public ULID, and the full in-app wording. FCM is Google's service, so a message naming a child leaves India; added as a question for the lawyer (document 15, D10).
- The Twig filter `number_in` is allowed in `DocumentFilters` but is not in decision 69's list.
- Approval reminders for waiting steps are not built (decision 63 deferred them to M2; M2 added only the waiting, decided and no-approver messages).
- Decision 63 names fee concessions as "Phase 3"; fees are Phase 4a.
- Security headers (CSP, HSTS, nosniff, frame-ancestors) are not sent; document 17 planned them for Phase 1a.
- No route-coverage test that every signed-in route has a permission or a policy check.
- Moving to another school by handoff does not ask for the two-step code again; document 07 says it should. Harmless today (the person passed it at sign-in), but different from the design.
- Idle timeouts are constants (2 hours staff, 30 days parents); the design says each school can set them (M4).
- Reaching a school's daily one-time-code cap only reports an exception; nobody is alerted directly.
- Gotenberg shares the default Docker network; only Chromium's allow-list keeps templates off the network.
- CI has dependency audits but no secret scanning.
- The Bus Conductor role exists in the templates but has no column in document 08's matrix.
- Document 14 describes alerting when `partitions:ensure` fails and a partition-pruning test; neither exists. `docs/runbooks/` does not exist yet.
- The module-to-module dependency and cycle checks in document 05 are not tests yet; they come with the second business module.
- Hosting memory: with ClamAV (about 1.5 GB, decision 59) the proposed Lite server needs about 9.5 GB against its 8 GB; to settle with the hosting choice (document 13).
- A suspended organization's schools are read-only, but the messaging pipeline itself does not refuse to send for them; only scheduled fan-out skips them.
- `SchoolFanOut` runs each school's scheduled work in the scheduler process, not as one queued job per school as document 03 first said; fine at today's size, no decision recorded.
- `ArchTest` already has a rule for `App\Integrations`, which does not exist yet (planned for payments, biometric and GPS adapters).
- Name clash ahead: the ERD's master list `document_types` (kinds of uploaded student documents, Phase 2) and the documents engine's `DocumentType`; rename one before Phase 2.

- Not in Phase 1a M3 (decision 41): staff invitations (Phase 2), re-verification of dormant numbers (Phase 2). Impersonation was built in Phase 1b M3 part E (decision 76).
- Only the platform engines' permissions (access, approvals, audit, custom fields, documents, messaging, sequences, platform console) and school setup's exist; the rest of the matrix arrives with each module (decision 45).
- When a default role changes in a release, a school that edited its copy is not yet shown the difference (document 08, Section 10).
- Platform roles cannot be managed on screen yet; Meena (Super Admin) is the only platform person, from the demo seeder. Adding platform staff comes with a later part of the Super Admin console.
- Permissions are worked out per request, not cached (decision 47).
- The framework's queue tables (`jobs`, `failed_jobs`) are readable by the application role across tenants; payloads hold IDs, not records.
- No SMS is sent: the only SMS driver is the fake one, which writes to the log (decision 65). Reset emails are really sent (Mailpit locally). Until a provider is chosen, a text-message sign-in code cannot be sent in production (the fake driver is refused there).
- Provider delivery-report webhooks are not built; they arrive with the first real provider. Push has only been tested against a faked FCM; there is no Firebase project yet.
- A paid template's approval status is set by the school itself on the wording screen, after it registers the template with the provider; nothing checks it with the provider.
- If a message job fails after the in-app message went and is retried, the in-app message can arrive twice.
- Documents: amounts in words are in English and Hindi only; Tamil waits for a native reader (decision 71). No default templates ship yet, because no module issues documents; each module brings its own. Bulk generation (a whole class's report cards) and barcodes come with the modules that need them.
- A verification code is checked by anyone who has it, by design; it is 16 characters from 32 (80 bits), and the check is limited to 20 a minute per address.
- All Tamil and Hindi text is a machine-assisted draft that a native reader must review before schools use it.
- The chosen language is remembered in the browser, not saved to the person's account (`users.locale` exists but nothing writes it yet).
- When the server fails, a page shows its own error and a toast also appears with the reference. Slightly repetitive; to revisit with real modules.
- The DataTable's export only raises an event; the first real export comes with a module.
- Signing out ends only the session on that address; the other schools' sessions stay until signed out from the device list. This matches document 07.
- Custom domains can now be verified in the console (M3 part A), but a verified domain is not yet added to Reverb's allowed origins or to the bucket's CORS rules (decision 60), so live updates and browser uploads will not work on a custom domain until that is done. Caddy's on-demand TLS check (decision 14) comes with the first deploy.
- The per-model API isolation tests need a real module; today two test-only tables stand in for one.
- Locally the owner role is a PostgreSQL superuser (the Docker default). Production should use a non-superuser owner.
- If the database connection drops and reconnects in the middle of a request, the tenant settings are lost and the rest of that request sees no rows. It fails closed, but it is not handled gracefully.
- No frontend unit tests; the screens are covered by the 22 Playwright journeys and checks by hand.
- CI on GitHub: the frontend and browser-journey jobs pass. The backend job failed on both runs so far (05/12/2026) only because the empty `tests/Unit` folder is not in git, so Pest could not find it; a `.gitkeep` is added and the next push should show it green.
- Gaps carried from Phase 0: Mermaid diagrams unrendered; compliance register and accounting rules unreviewed; estimates unverified.
