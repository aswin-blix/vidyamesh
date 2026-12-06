# 16 – School Onboarding Checklist

Phase 0 deliverable 16. Everything that must happen to take a school from signing up to daily use, who does it, and how long it usually takes. This list is the content of the **implementation tracker** in the Super Admin console (one row per item per school). The school's own setup wizard (Settings → Set up your school, decision 82) marks C1 and C2 done and C3 in progress when the school finishes those steps; everything else is marked in the console.

Updated 06/12/2026 to match decisions 65, 66, 67, 71, 72, 75 and 82.

_Built (decision 75):_ Section 2 is the console's **Implementation** page. The items are declared in `app/Platform/Console/Implementation/checklist.php` with the numbers used here, so a change to this list is made in both places. Every school gets the rows when it is created; approving a sign-up marks A1 to A3 done. Each item has a status, the Vidyamesh person responsible, a due date, the date it was done and notes.

> Lead times are typical figures from general experience of these processes in India and vary by provider and by how quickly the school supplies documents. Confirm each with the chosen provider.

## 1. The critical path

Three approvals are outside Vidyamesh's and the school's control. They decide the go-live date, so they start on day one, in parallel with everything else.

| Approval | Typical lead time | Why it takes long |
|---|---|---|
| Payment gateway merchant account for a trust or society | 1 to 3 weeks | The gateway verifies the entity's registration, PAN, bank account, and signatories; trusts and societies are asked for more documents than companies |
| SMS: DLT entity registration, sender ID, and templates | 1 to 2 weeks | Entity verification by the telecom operator, then each sender ID and each template is approved separately |
| WhatsApp Business: business verification, number, and templates | 1 to 2 weeks | Meta verifies the business; the display name and each template are reviewed |

**A realistic school onboarding is 3 to 4 weeks from sign-up to go-live,** almost all of it waiting for these three. With them already in place, the rest takes about a week.

```mermaid
gantt
    dateFormat  YYYY-MM-DD
    axisFormat  Day %d
    title Typical onboarding (day of the month = days from sign-up)

    section Approvals (start day 1)
    Gateway merchant account      :a1, 2027-01-01, 18d
    DLT entity, sender, templates :a2, 2027-01-01, 12d
    WhatsApp verification, templates :a3, 2027-01-01, 12d

    section Setup
    Sign-up and approval          :b1, 2027-01-01, 2d
    Setup wizard and structure    :b2, after b1, 3d
    Collect and clean Excel data  :b3, 2027-01-02, 8d
    Import students, staff, balances :b4, after b3, 3d
    Fee structures and demands    :b5, after b4, 3d
    Templates (receipt, TC, ID)   :b6, after b2, 5d

    section Go-live
    Staff training                :c1, after b5, 3d
    Parallel run and checks       :c2, after c1, 4d
    Go-live                       :milestone, after c2, 0d
```

## 2. Checklist

**Owner:** S = school, V = Vidyamesh, B = both. **Blocks go-live:** whether the school can start without it.

### A. Sign-up and agreement
| # | Item | Owner | Blocks go-live |
|---|---|---|---|
| A1 | Sign-up form: organization, school, board, affiliation or recognition number, UDISE code, contact person | S | Yes |
| A2 | Verification documents: registration of the trust or society, recognition or affiliation letter, authorisation of the contact person | S | Yes |
| A3 | Approval by Vidyamesh; plan and trial dates set | V | Yes |
| A4 | Terms of service and Data Processing Agreement accepted | S | Yes |
| A5 | School names its data-protection contact and its administrator | S | Yes |

_Built (decision 74):_ A1 to A3 are the public sign-up at `app.{base}/sign-up`, with the email and mobile confirmed and the three documents uploaded, and the console's **Sign-ups** page, where approval starts the trial and makes the contact person the first administrator. A4 waits for the texts of the terms and the DPA. The administrator part of A5 is the contact person; the data-protection contact comes with school settings (M4).

### B. Approvals to start on day one
| # | Item | Owner | Blocks go-live |
|---|---|---|---|
| B1 | Gateway: application with entity documents, PAN, bank proof, signatory KYC; one account per legal entity that will collect online | S, with V guiding | Only online payments |
| B2 | Gateway: keys and webhook secret entered; ₹1 test payment and refund pass | B | Only online payments |
| B3 | DLT: entity registration; sender ID (header) | S, with V guiding | Only SMS |
| B4 | DLT: Vidyamesh's standard templates submitted (absence, fee reminder, receipt, circular, emergency) in English and Tamil, and each approved template's DLT ID entered against the school's message template | B | Only SMS |
| B5 | WhatsApp: business verification; phone number that is not already on WhatsApp; display name | S, with V guiding | Only WhatsApp |
| B6 | WhatsApp: standard templates submitted and approved; approved names entered against the school's message templates | V | Only WhatsApp |
| B7 | Messaging credits purchased and added to the school's wallet for each paid channel (by Vidyamesh with `messaging:topup` until the Super Admin console has top-ups) | S, then V | Paid channels |

Sign-in codes and password-reset messages are not school messages: they go out on Vidyamesh's own templates and are paid by the platform (decision 66), so B3 to B7 do not block sign-in. A paid channel is used only with the school's approved template for that channel and language (decision 65).

A school can go live on in-app and push notifications alone while B3 to B6 finish, and on counter collection alone while B1 finishes.

### C. School setup
| # | Item | Owner | Blocks go-live |
|---|---|---|---|
| C1 | Profile, logo, letterhead, signature and stamp images | S | Yes |
| C2 | Legal entities and bank accounts; accounting basis chosen with the auditor (Settings → Legal entities, by the Group Admin; decision 79) | S | Yes, for fees |
| C3 | Academic year dates, terms, working days, holidays | S | Yes |
| C4 | Classes, sections, shifts, medium, streams, houses | B | Yes |
| C5 | Subjects per class, language and elective groups | B | For academics |
| C6 | Number series: admission, receipt (per entity), TC, employee code, continuing from the school's last numbers | B | Yes |
| C7 | Roles reviewed; approval thresholds set | S | Yes |
| C8 | Custom fields the school needs | B | No |
| C9 | Attendance mode, cut-off time, lock period | S | For attendance |
| C10 | Custom domain, if the school wants one: added in the console, then a CNAME to `domains.{base}` or, for a bare domain, a TXT record `_vidyamesh.{host}` with the token; verified, then made primary if wanted. The platform subdomain keeps working throughout (decision 72) | B | No |

### D. Data migration
| # | Item | Owner | Blocks go-live |
|---|---|---|---|
| D1 | Collect the school's files: students, guardians, staff, fee dues, last receipt and TC numbers | S | Yes |
| D2 | Clean-up pass with the school: duplicate students, missing mobile numbers, class names, date formats | B | Yes |
| D3 | Dry-run import; error file fixed; live import of staff | B | Yes |
| D4 | Live import of students, guardians, enrollments | B | Yes |
| D5 | School checks class-wise strength against its own registers and signs off | S | Yes |
| D6 | Photos uploaded in bulk (file name = admission number) | S | No |
| D7 | Opening fee balances imported; control total agreed with the Accountant | B | Yes, for fees |
| D8 | Opening account balances entered (trial balance as on the start date) | S, with auditor | For full accounts |
| D9 | Guardian mobile numbers verified (first OTP login or first delivered message) | — | No (tracked as a percentage) |

### E. Fees
| # | Item | Owner | Blocks go-live |
|---|---|---|---|
| E1 | Fee heads mapped to entities, bank accounts, and income accounts | B | Yes, for fees |
| E2 | Fee structures per class and category; installments and due dates | B | Yes, for fees |
| E3 | Concessions and RTE students marked | S | Yes, for fees |
| E4 | Late fee rule and reminder schedule (or decided: none) | S | No |
| E5 | Demands generated; five sample students checked against the school's own calculation | B | Yes, for fees |
| E6 | Receipt template approved by the school in print. Amount in words is available in English and Hindi; Tamil waits for a native speaker to check the rules (decision 71) | S | Yes, for fees |
| E7 | Cashiers trained; a test day-end closing done | B | Yes, for fees |

### F. Documents and templates
| # | Item | Owner | Blocks go-live |
|---|---|---|---|
| F1 | TC template in the state or board format, checked in English and Tamil print | B | No |
| F2 | ID card template | B | No |
| F3 | Bonafide and other certificates | B | No |
| F4 | Report card template (when Examinations is in use) | B | For exams |

### G. People and training
| # | Item | Owner | Blocks go-live |
|---|---|---|---|
| G1 | Staff invited; logins accepted | S | Yes |
| G2 | Class teachers and subject allocations set | S | For attendance |
| G3 | Training: office and admin (2 hours), accounts and cashiers (2 hours), teachers (1 hour, on their phones) | V | Yes |
| G4 | Parent announcement drafted: how to install the app and log in | B | Yes |
| G5 | Parent notice and consents published | S | Yes |

### H. Go-live
| # | Item | Owner | Blocks go-live |
|---|---|---|---|
| H1 | Parallel run: attendance for three days and fee collection for two days alongside the old method | S | Recommended |
| H2 | Go-live checks pass (Section 3) | V | Yes |
| H3 | Parents invited in batches by class | S | — |
| H4 | First-week support: daily check-in with the school admin | V | — |
| H5 | Review after 30 days: adoption figures, open issues | B | — |

## 3. Go-live checks (automatic, shown in the tracker)

The console shows each as pass or fail on the school's checklist, worked out when the page opens. Each is added with the module it reads (decisions 75, 79): a module declares it with `GoLiveChecks::define()`. Built so far: the first one, from school setup. Until all are built, H2 is marked by hand.

- At least one legal entity with a bank account and an accounting basis _(built, decision 79: an active entity with an active account)_
- An active academic year with sections, and every section has a class teacher
- Every active student has an enrollment in the active year and at least one guardian with a mobile number
- Number series set for admission and receipts
- Fee demands exist for at least 95% of enrolled students (if the fee module is on)
- Trial balance balances; the fee receivable equals the student ledger
- A receipt, a TC, and an ID card have each been generated once from the school's templates
- At least one paid messaging channel has the school's templates approved and credit in its wallet, or the school has accepted going live on app notifications only
- A test payment and refund have passed (if online collection is on)
- Every staff member with a role has accepted their invitation

## 4. What Vidyamesh prepares once, for all schools

| Item | Why |
|---|---|
| A guide with screenshots for DLT registration, WhatsApp verification, and gateway application | These are the steps schools get stuck on |
| Standard message templates in English and Tamil, written to pass DLT and WhatsApp review | Rejected templates cost a week |
| Excel templates with examples and a "common mistakes" sheet | Fewer failed imports |
| Default document templates for Tamil Nadu State board, Matriculation, and CBSE | A school starts from something close to its own |
| Training videos of ten minutes or less per role | Staff turnover is high; retraining must be cheap |
| A demo school with realistic data | For training mode and for sales |

## 5. Vidyamesh's own setup, before the first school

These also have lead times and belong on the Phase 1 and 3a plans.

| Item | Typical lead time | Needed by |
|---|---|---|
| Company details and GSTIN for invoices | — | 1b |
| Messaging provider account and platform-level DLT registration as a telemarketer or through the provider, with the platform's own sign-in templates (one-time code, password reset) approved (decision 66) | 1 to 2 weeks | 3a |
| Firebase project and service account for push notifications (decision 67) | A day | 3a |
| WhatsApp provider onboarding as a solution partner or through a provider | 1 to 3 weeks | 3a |
| Gateway partner or platform account (for split settlement, if used) | 2 to 4 weeks | 4a |
| Google Play developer account as an organization (needs a D-U-N-S number) | 2 to 5 weeks including the D-U-N-S number | 3a |
| Apple Developer Program as an organization (also needs a D-U-N-S number) | 2 to 5 weeks | 3a |
| First app review on each store | A few days to 2 weeks | 3a |
| Legal documents (terms, DPA, privacy policy, notices) | 2 to 4 weeks | Before the first real school |

The store accounts are the item most often forgotten. Applying for the D-U-N-S number during Phase 1a costs nothing and removes a month from the Phase 3a schedule.
