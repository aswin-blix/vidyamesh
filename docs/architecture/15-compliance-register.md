# 15 – Compliance Register

Phase 0 deliverable 15. Each legal or regulatory item, where it comes from, which feature covers it, and its review status.

> **This is an engineering checklist, not legal advice.** Every row is written from general knowledge of Indian law and practice as of December 2026 and is marked **To verify**. A lawyer (data protection, education) and a chartered accountant (tax, trust accounting) must confirm each row before the phase that builds it. Sources are named so the reviewer can check them; section numbers and dates in particular must be confirmed.

Status values: **To verify** (not yet reviewed), **Confirmed**, **Changed** (reviewer corrected it), **Not applicable**.

_Updated 05/12/2026: rows that are partly built now say what exists, with the decision number. No row has been reviewed yet, so every status is still **To verify**._

## 1. Data protection and privacy

| # | Requirement | Source | How Vidyamesh covers it | Phase | Status |
|---|---|---|---|---|---|
| D1 | A school decides why and how student data is used (Data Fiduciary); Vidyamesh processes it on the school's instructions (Data Processor), under a contract | Digital Personal Data Protection Act 2023; DPDP Rules 2025 | Data Processing Agreement accepted at sign-up and stored; sub-processor list published; platform staff reach school data only by logged impersonation. _Built so far:_ the Super Admin console sees organizations, schools and domains only, and every change it makes goes to the platform audit log with old and new values (decision 72). Sign-up (part C, decision 74) is built: its records are reachable only by the console, and unfinished ones are deleted after 7 or 60 days. Acceptance of the terms and the Data Processing Agreement is not recorded yet: it waits for their texts. Impersonation (part E, decision 76) is built: it needs a reason and a time limit of at most an hour, is written to the platform and the school's audit log, and the school's administrators see every session under **Support sessions**. | 1b | To verify |
| D2 | Notice to parents of what is collected and why, in clear language and in the languages the school uses | DPDP Act (notice) | Editable privacy notice per school in English and Tamil; shown at first login and on the admission form | 2 | To verify |
| D3 | Verifiable consent of a parent before processing a child's data, unless an exemption applies | DPDP Act (children's data); Rules' provisions and exemptions for educational institutions | `consents` table per guardian, student, and purpose, with version, time, and method; whether an exemption removes the need for consent for core schooling is **the key question for the lawyer** | 2 | To verify |
| D4 | No tracking, behavioural monitoring, or targeted advertising directed at children, except as exempted | DPDP Act (children's data) and Rules | No advertising anywhere; bus tracking, biometric attendance, and AI risk scores are off by default, switched on per school, with a recorded basis and parent consent | 3a, 8, 9 | To verify |
| D5 | Rights to access, correct, and erase personal data, and to nominate | DPDP Act (rights of the Data Principal) | Parent can view data in the app; `data_requests` workflow with due dates; corrections through the approval engine; erasure limited by records the school must keep | 3b | To verify |
| D6 | Use data only for the stated purpose; keep it no longer than needed | DPDP Act (purpose and storage limitation) | Retention schedule (document 14); archive and delete jobs; purpose recorded with each consent. _Built so far:_ large logs are partitioned by month so whole months can be archived or dropped (decision 61); unconfirmed uploads are removed after a day (decision 60). The archive and delete jobs are not built. | 1b onward | To verify |
| D7 | Reasonable security safeguards | DPDP Act; Rules | Document 17 (threat model), encryption of sensitive columns, access logging, row-level security. _Built so far:_ forced row-level security on every tenant table with isolation tests in CI; two-step sign-in required for platform staff; two-step secrets and push tokens encrypted; sensitive values written to the audit log as `[hidden]` (decision 57); files virus-scanned with ClamAV on servers (decision 59) and served only by short signed URLs after a permission check. | 1a | To verify |
| D8 | Notify the Data Protection Board and affected people of a personal data breach | DPDP Act; Rules (timelines) | Breach runbook: detect, contain, assess, notify the school (the fiduciary) at once, help it notify; platform incident log | 1a (runbook) | To verify |
| D9 | Grievance contact for data matters | DPDP Act | Each school names a contact; Vidyamesh names its own; both shown in the app | 2 | To verify |
| D10 | Cross-border transfer only as permitted | DPDP Act (transfer restrictions) | All data and backups in India; sub-processors that process outside India (if any, for example error tracking) receive no personal data. Fonts are served from our own address, not Google Fonts (decision 49). **For the lawyer:** push notifications go through Firebase Cloud Messaging (decision 67) and carry the in-app wording of each message, which may name a child; where FCM processes that text must be checked, or push must carry only a short neutral line. | 1a | To verify |
| D11 | Return or delete data when the contract ends | DPDP Act; contract | Tenant export in open formats; deletion after the retention period with a deletion certificate | 1b | To verify |
| D12 | Report security incidents within the directed time; keep logs for 180 days in India | CERT-In Directions of April 2022 | Log retention of 180 days in India; incident runbook with the reporting step | 1a | To verify |
| D13 | Aadhaar cannot be demanded as a condition of admission; the number must be protected and not displayed | Aadhaar Act 2016 and regulations; Supreme Court judgment of 2018 | Optional field; last four digits by default; full number only if the school enables it, encrypted, masked, access-logged. _Built so far:_ document templates can print Aadhaar only through the `mask_aadhaar` filter (decision 69). Students keep the last four digits; a school that switches on the full number in Settings → Modules keeps it encrypted with a check digit test, shown masked, whole only with `students.aadhaar.view_full` and every showing logged (decision 96). The admission form does not require it. | 2 | To verify |
| D14 | Reasonable security practices for sensitive personal data (until fully replaced by the DPDP regime) | Information Technology Act 2000, section 43A, and the 2011 Rules | Same safeguards as D7 | 1a | To verify |

## 2. Child safety

| # | Requirement | Source | How Vidyamesh covers it | Phase | Status |
|---|---|---|---|---|---|
| C1 | Staff who learn of a sexual offence against a child must report it | Protection of Children from Sexual Offences Act 2012 | Confidential concern reporting visible only to the designated officer, with a reminder of the reporting duty and a record of action taken | 7 | To verify |
| C2 | Background and police verification of staff, drivers, and attendants | Board and state safety guidelines | Verification date and document on staff and driver records; expiry alerts. _Built (decision 101):_ the police verification date on each staff record, the certificate as a staff document with its expiry, and a "Police verification not done" filter on the staff list; reminders before expiry come with the compliance tracker | 2, 7 | To verify |
| C3 | Committees: child protection, anti-bullying, internal complaints (workplace harassment), parent-teacher association | POCSO guidelines; Sexual Harassment of Women at Workplace Act 2013; board bye-laws; state rules | Committee records with members, terms, and meeting minutes | 7 | To verify |
| C4 | A child is released only to an authorised person | School safety guidelines | Authorized pickup list with photos; gate pass with one-time code to the parent | 2, 7 | To verify |
| C5 | Transport safety: vehicle documents, driver licence, attendant | Motor Vehicles Act and rules; state school-bus rules; court guidelines | Document expiry alerts; attendant and driver records; bus attendance | 7 | To verify |

## 3. Education regulation

| # | Requirement | Source | How Vidyamesh covers it | Phase | Status |
|---|---|---|---|---|---|
| E1 | 25% of entry-class seats for children from disadvantaged groups, with state reimbursement | Right of Children to Free and Compulsory Education Act 2009, section 12(1)(c); Tamil Nadu RTE Rules 2011 | RTE flag, separate seat count, zero-fee plan, reimbursement claim statement and receivable | 2, 4a | To verify |
| E2 | No detention or expulsion rules for elementary classes, as amended and as adopted by the state | RTE Act section 16 as amended in 2019; state notifications | Promotion rules are per class and configurable; default presets follow the state's current rule | 5 | To verify |
| E3 | Age norms for admission to entry classes | NEP 2020; state orders | Age cut-off rule per class | 2 | To verify |
| E4 | Admission and Withdrawal Register, attendance registers, TC register, fee and stock registers in prescribed form | Tamil Nadu Private Schools (Regulation) Act 2018 and Rules; Code of Regulations for Matriculation Schools; board bye-laws | Printable registers in the state layout; entries amended by dated correction, never overwritten | 2, 3a, 4a | To verify |
| E5 | Transfer Certificate in the prescribed format, countersigned where required | State rules; board bye-laws | TC templates per state and board; serial numbers; register | 2 | To verify |
| E6 | Fees not above the amount fixed for the school | Tamil Nadu Schools (Regulation of Collection of Fee) Act 2009; the fee determination committee's orders | Approved fee per class and year recorded; warning when a structure exceeds it; no capitation-style heads in the presets | 4a | To verify |
| E7 | Student data in the state system | Tamil Nadu EMIS (school education department) | EMIS number on the student; exports in EMIS field order | 2 | To verify |
| E8 | Annual school and student data | UDISE+ (Ministry of Education) | UDISE code; required student fields; export sheets | 2 | To verify |
| E9 | APAAR ID and PEN for students | Ministry of Education and board circulars | Fields on the student; parental consent for APAAR recorded | 2 | To verify |
| E10 | CBSE: registration (Class 9, 11) and List of Candidates (10, 12) data; subject codes; internal assessment upload | CBSE Examination Bye-laws and annual circulars | Board subject codes; export in the board's format | 5 | To verify |
| E11 | CBSE: mandatory public disclosure on the school website; teacher training hours | CBSE Affiliation Bye-laws 2018 and circulars | Compliance tracker feeds the disclosure page; training-hours log | 6, 7 | To verify |
| E12 | State board and Matriculation: common syllabus and assessment pattern; nominal rolls for public exams | Tamil Nadu Uniform System of School Education Act 2010; Directorate of Government Examinations | Assessment presets; nominal roll export | 5 | To verify |
| E13 | Holistic Progress Card | NEP 2020; NCERT PARAKH templates; board adoption circulars | HPC template with competency ratings and self, peer, and teacher sections | 5 | To verify |
| E14 | Staff qualifications | NCTE regulations; RTE Act; board bye-laws | Qualification and eligibility records per teacher | 2 | To verify |
| E15 | Recognition, building, fire, sanitation, and structural safety certificates kept current | State recognition rules; board affiliation bye-laws; local fire service rules | Compliance tracker with expiry alerts | 7 | To verify |

## 4. Tax, payroll, and accounts

| # | Requirement | Source | How Vidyamesh covers it | Phase | Status |
|---|---|---|---|---|---|
| T1 | Core education services by a school to its students are exempt from GST; some supplies may not be | GST exemption notifications for educational institutions | GST rate per fee head, default exempt; taxable heads show GST on the receipt | 4a | To verify |
| T2 | Vidyamesh charges 18% GST on its subscription; e-invoice above the turnover threshold | CGST Act; e-invoicing notifications | SaaS invoices with GSTIN, HSN/SAC, IRN and QR when applicable | 1b | To verify |
| T3 | Schools may deduct TDS when paying Vidyamesh | Income-tax Act (TDS on fees for technical or professional services, or contracts) | TDS amount recorded against each invoice payment | 1b | To verify |
| T4 | Tuition fee certificate for a parent's deduction claim | Income-tax Act section 80C | Certificate showing tuition fees paid in the financial year, excluding non-qualifying heads | 3b | To verify |
| T5 | Donation receipts and annual donor statement for approved trusts | Income-tax Act section 80G; Forms 10BD and 10BE | Optional donations module | 9 | To verify |
| T6 | Trusts keep books and are audited; income applied to objects | Income-tax Act sections 11, 12, 12AB; trust and society law | Double-entry books per entity; statements in trust format; fund accounts | 4a, 4b | To verify |
| T7 | Provident fund and ESI contributions and returns | EPF Act 1952; ESI Act 1948 | Payroll calculation and monthly return data | 8 | To verify |
| T8 | Professional Tax by half-yearly income slabs, paid to the local body | Tamil Nadu local body laws (municipal and panchayat Acts) | State-wise slab tables with Tamil Nadu's half-yearly method as the first preset | 8 | To verify |
| T9 | TDS on salaries; Form 16 | Income-tax Act section 192 | Tax computation under both regimes; Form 16 data | 8 | To verify |
| T10 | Gratuity and bonus where applicable | Payment of Gratuity Act 1972; Payment of Bonus Act 1965 | Service-period tracking; calculation at exit | 8 | To verify |
| T11 | Receipts for fees; records kept for the statutory period | State fee rules; Income-tax Act | Numbered receipts that are cancelled, never deleted; retention of 8 financial years by default | 4a | To verify |

## 5. Payments and messaging

| # | Requirement | Source | How Vidyamesh covers it | Phase | Status |
|---|---|---|---|---|---|
| P1 | Card data handled only by certified parties | RBI directions; PCI DSS | Provider-hosted checkout; no card data stored or seen | 4a | To verify |
| P2 | Vidyamesh must not pool customers' money unless authorised as a payment aggregator | RBI Payment Aggregator directions | Each school's own merchant account, or the provider's split settlement | 4a | To verify |
| P3 | Recurring mandates need customer registration and pre-debit notice | RBI e-mandate framework | Mandates created through the provider's flow; pre-debit notice by the provider | After 4a | To verify |
| P4 | Commercial SMS only from registered entities, headers, and templates | TRAI Telecom Commercial Communications Customer Preference Regulations 2018 (DLT) | Entity, header, and template IDs stored and sent; template manager. _Built so far:_ each school's DLT template ID and approval status per message and language; SMS is not sent without an approved row (decision 65). The approval status is set by the school, not checked with the provider. | 3a | To verify |
| P5 | Service and transactional messages distinguished from promotional; consent and preference respected | TRAI regulations | Message categories; opt-out for promotional; quiet hours. _Built in Phase 1b M2 (decision 65):_ every template has a category; transactional messages cannot be switched off, service and promotional ones can per channel; quiet hours 21:00–07:00 IST unless the person chose otherwise, except emergencies. | 1b | To verify |
| P6 | WhatsApp messages only with opt-in and approved templates | WhatsApp Business Platform policy | Opt-in recorded; approved templates only. _Built so far:_ WhatsApp template name and approval status per school row; no WhatsApp message without an approved row (decision 65). Opt-in recording comes with guardians (Phase 2). | 3a | To verify |
| P7 | Accessible digital services | Rights of Persons with Disabilities Act 2016; accessibility standards | WCAG 2.1 AA target with automated and manual checks. _Built so far:_ brand colours adjusted for 4.5:1 text contrast (decision 54), skip link, keyboard focus kept inside drawers and dialogs. No automated accessibility check runs in CI yet. | 1a onward | To verify |

## 6. Vidyamesh's own documents

Needed before the first paying school, drafted by a lawyer:

| Document | Purpose |
|---|---|
| Terms of service | The contract with the school |
| Data Processing Agreement | D1, D11 |
| Privacy policy | For the platform itself |
| Sub-processor list | Hosting, email, messaging, error tracking, payments |
| Service levels and support policy | What uptime and response times are promised on which plan |
| Acceptable use policy | What schools may not do (for example bulk promotional messaging) |
| Parent-facing notice and consent templates | D2, D3, D4, in English and Tamil |

## 7. Review plan

| When | Who | What |
|---|---|---|
| Before Phase 2 stores a real school's data | Data protection lawyer | Section 1, Section 6, and the consent question in D3 |
| Before Phase 4a | Chartered accountant | Section 4 (T1, T6, T11), and document 10 |
| Before Phase 3a go-live | Lawyer | Section 5 (P4 to P6); Section 3 registers and TC formats with a Tamil Nadu school administrator |
| Before Phase 5 | A CBSE and a state-board examination in-charge | E2, E10, E12, E13 |
| Before Phase 8 | Chartered accountant or payroll specialist | T7 to T10 |
| Yearly | All | Re-check every row; laws and board circulars change |
