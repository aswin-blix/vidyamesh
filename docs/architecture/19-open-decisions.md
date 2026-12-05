# 19 – Open Decisions for the Product Owner

Phase 0 deliverable 19. Every choice that is the product owner's to make, with the default that will be used until it is made, and the date by which it starts to cost something. Confirmed decisions are in `docs/DECISIONS.md`.

## 1. Needed to approve Phase 0

These are the defaults that Phase 1a builds on. Approving Phase 0 confirms them unless you say otherwise.

| # | Decision | Default | If you choose differently |
|---|---|---|---|
| 1 | Language for code | **Decided 05/12/2026:** JavaScript with JSDoc on the front end | TypeScript adds safety and some setup time; changing after Phase 1a is costly |
| 2 | Repository layout | One repository: `backend/`, `frontend/`, `infra/` | Two repositories make matching API and screen changes harder |
| 3 | Hosting | **Deferred 05/12/2026** until the system runs locally. Proposal: Lite profile on DigitalOcean, Bangalore | AWS Lightsail Mumbai is the alternative (INR billing, less CPU) |
| 4 | School addresses | `{school}.vidyamesh.in`; custom domains offered after go-live | — |
| 5 | Mobile app | **Confirmed 05/12/2026:** one Vidyamesh app for all schools (Capacitor), Android first | Per-school branded apps from the start add weeks and a store listing per school |
| 6 | Roles design | Three scopes (platform, organization, school) with a resolver, as in document 03 | — |
| 7 | Launch languages | English, Tamil, Hindi | Dropping Hindi from launch saves a little translation work |
| 8 | Board presets | Tamil Nadu State board, Matriculation, CBSE first; ICSE next | — |

## 2. Needed before a named phase

| # | Decision | Default until decided | Needed before | Why then |
|---|---|---|---|---|
| 9 | Accrual or cash basis (per legal entity) | Both are built; an entity cannot post until it chooses | The first school collects fees (end of 4a) | Hard to change once books have entries |
| 10 | Messaging provider for SMS, WhatsApp, and voice | Fake driver | Start of 3a, and earlier for the first school's registrations | Provider onboarding and DLT take weeks |
| 11 | Pricing model, plans, and limits | Sample plans, editable | The first paying school | Needed on the first invoice |
| 12 | First payment gateway | Razorpay, school's own merchant account | Start of 4a | Test account and adapter |
| 13 | Split settlement or separate merchant accounts when a campus has two legal entities | Separate accounts; the parent pays each entity separately | 4a M5 | Changes the parent's payment screen |
| 14 | Who bears online payment charges | School bears them; configurable per mode | 4a M5 | Shown to the parent at checkout |
| 15 | Attendance default | Daily, once a day, locked after 24 hours | 3a | Each school can change it |
| 16 | Global search | PostgreSQL full-text | 1a | A search engine is added only if one school outgrows it |
| 17 | Aadhaar storage | Last four digits unless the school turns on the full number | 2 | Legal review |
| 18 | Sell direct, through resellers, or both | Direct first | Before the partner portal (Phase 9) | — |
| 19 | Support model: who answers schools, in which languages, in what hours | Not defined | First live school | Sets what the support ticket module needs |
| 20 | Uptime and support commitments per plan | None promised on the Lite profile | First paying school | Goes into the terms |

## 3. People and reviews to arrange

Not decisions, but only the product owner can arrange them.

| # | Item | Needed before |
|---|---|---|
| 21 | A data protection lawyer for the compliance register, terms, DPA, and parent notice | Phase 2 stores real data |
| 22 | A chartered accountant who audits school trusts, to review document 10 | Phase 4a |
| 23 | Sample files from two or three schools: student Excel, fee structure, receipt, TC, admission register, report cards | Phases 2, 4a, 5 |
| 24 | A native Tamil reader to review the interface and printed documents | Phase 1b onward |
| 25 | A first pilot school | During Phase 2 |
| 26 | D-U-N-S number, then Google Play and Apple developer accounts | Apply during 1a |
| 27 | An independent code and security review | Before the first paying school |

## 4. Product choices that can wait

Recorded so they are not forgotten. Each has a default in the spec.

| # | Decision | Default |
|---|---|---|
| 28 | Ranking on report cards | Off |
| 29 | Late fees | None until a school sets a rule |
| 30 | Payment allocation order | Oldest due first, then fee head priority |
| 31 | Blocking hall tickets or report cards for fee dues | Off; a school setting |
| 32 | Parent-teacher messaging | Off until the school sets office hours |
| 33 | Bus tracking, biometric attendance, AI features | Off; each needs the school's opt-in and legal clearance |
| 34 | White-label apps, DigiLocker, canteen, donations | Phase 9, on demand |
| 35 | Dedicated database for large customers | Documented path only |
| 36 | Dark mode | Tokens ready; not built |

## 5. Already decided

For reference; full reasons are in `docs/DECISIONS.md`.

| Decision | Choice |
|---|---|
| Database | PostgreSQL with row-level security |
| Accounting scope | Full double-entry |
| Delivery priority | Fastest path to a live school |
| Team | The product owner and Claude |
| Board coverage | Board-neutral design with presets |
| First market | Tamil Nadu |
| Accounting basis, messaging provider, pricing | Deferred by the product owner (rows 9 to 11 above) |
