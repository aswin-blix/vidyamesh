# 19 – Open Decisions for the Product Owner

Phase 0 deliverable 19. Every choice that is the product owner's to make, with the default that will be used until it is made, and the date by which it starts to cost something. Confirmed decisions are in `docs/DECISIONS.md`.

_Updated 05/12/2026: items settled since Phase 0 now name their decision number. Phase 0 was approved with the Section 1 defaults standing (decision 29)._

## 1. Needed to approve Phase 0

These are the defaults that Phase 1a builds on. Approving Phase 0 confirmed them, except where a later decision changed them (decision 29).

| # | Decision | Default | If you choose differently |
|---|---|---|---|
| 1 | Language for code | **Decided 05/12/2026 (decision 26):** JavaScript with JSDoc on the front end | TypeScript adds safety and some setup time; changing after Phase 1a is costly |
| 2 | Repository layout | **Decided 05/12/2026 (decision 30, superseding 10):** one Laravel project at the repository root; the Vue app in `resources/js`, built by Laravel's Vite plugin; `infra/` for Docker and scripts. Vue still talks to the server only through `/api/v1`. | Two repositories make matching API and screen changes harder |
| 3 | Hosting | **Deferred 05/12/2026 (decision 28, superseding 8)** until the system runs locally. Proposal: Lite profile on DigitalOcean, Bangalore | AWS Lightsail Mumbai is the alternative (INR billing, less CPU) |
| 4 | School addresses | **Confirmed with Phase 0 (decision 29):** `{school}.vidyamesh.in`; custom domains offered after go-live. Custom domain verification (CNAME or TXT record) is built in the console (decision 72). The mobile app uses `app.{base}` with an `X-School` header (decision 38). | — |
| 5 | Mobile app | **Confirmed 05/12/2026 (decision 27):** one Vidyamesh app for all schools (Capacitor), Android first | Per-school branded apps from the start add weeks and a store listing per school |
| 6 | Roles design | **Confirmed with Phase 0 (decision 29), built in Phase 1a:** three scopes (platform, organization, school) with a resolver, as in document 03; stored in our own tables, not `spatie/laravel-permission` (decision 43); roles held through a membership (decision 44); worked out once per request, no Redis cache yet (decision 47) | — |
| 7 | Launch languages | **Confirmed (decisions 18, 29):** English, Tamil, Hindi. All three ship in the interface; Tamil and Hindi text still needs a native reader's review. | Dropping Hindi from launch saves a little translation work |
| 8 | Board presets | **Confirmed (decisions 17, 29):** Tamil Nadu State board, Matriculation, CBSE first; ICSE next | — |

## 2. Needed before a named phase

| # | Decision | Default until decided | Needed before | Why then |
|---|---|---|---|---|
| 9 | Accrual or cash basis (per legal entity) | Both are built; an entity cannot post until it chooses | The first school collects fees (end of 4a) | Hard to change once books have entries |
| 10 | Messaging provider for SMS, WhatsApp, and voice | Fake driver (decisions 6, 65; refused in production). Push uses FCM HTTP v1 directly (decision 67), with the fake push driver until a Firebase project exists. | Start of 3a, and earlier for the first school's registrations | Provider onboarding and DLT take weeks |
| 11 | Pricing model, plans, and limits | Built in Phase 1b M3 part B (decision 73): plans, prices and limits are data in the console, with three sample plans in the demo data. Real plans and prices are still the product owner's to set; message prices still come from config (decision 65). | The first paying school | Needed on the first invoice |
| 12 | First payment gateway | Razorpay, school's own merchant account | Start of 4a | Test account and adapter |
| 13 | Split settlement or separate merchant accounts when a campus has two legal entities | Separate accounts; the parent pays each entity separately | 4a M5 | Changes the parent's payment screen |
| 14 | Who bears online payment charges | School bears them; configurable per mode | 4a M5 | Shown to the parent at checkout |
| 15 | Attendance default | Daily, once a day, locked after 24 hours | 3a | Each school can change it |
| 16 | Global search | PostgreSQL full-text. Not built yet; the shell hides search behind the `search` flag (decision 52). Built in Phase 2 M2 part E3 across students and guardians, with case-insensitive matching instead of full-text search (decision 99). | First module with records to search (Phase 2) | A search engine is added only if one school outgrows it |
| 17 | Aadhaar storage | Last four digits unless the school turns on the full number (built, decision 96) | 2 | Legal review |
| 18 | Sell direct, through resellers, or both | Direct first | Before the partner portal (Phase 9) | — |
| 19 | Support model: who answers schools, in which languages, in what hours | Not defined | First live school | Sets what the support ticket module needs |
| 20 | Uptime and support commitments per plan | None promised on the Lite profile | First paying school | Goes into the terms |

## 3. People and reviews to arrange

Not decisions, but only the product owner can arrange them.

| # | Item | Needed before |
|---|---|---|
| 21 | A data protection lawyer for the compliance register, terms, DPA, and parent notice. The sign-up will record acceptance of the terms and DPA once their texts exist (decision 74) | Phase 2 stores real data, and before the first real sign-up |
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
| 37 | Recorded classes: a video library by class, subject and chapter, with notes attached, viewing for the school's own students only and no downloads, watch reports, and a doubt corner where teachers answer (from a school services proposal the product owner reviewed, 08/12/2026) | Not in the spec. To plan after the parent app (Phase 3a M3). Video processing and streaming need a new service, which the product owner approves first; storage is a plan limit |
| 38 | AI doubt assistant: step-by-step answers in English or Tamil from the school's own lessons and notes, pointing to the moment of a recorded class, passing what it cannot answer to the teacher | Not in the spec. Waits for recorded classes (37) and the AI rules of the spec (Section V: no student data to an outside AI service without an agreement and the school's opt-in) |
| 39 | Online exams and quizzes with automatic marking | Not in the spec. A candidate for Phase 5 (Examinations) |
| 40 | Digital yearbook or newsletter: a yearly e-magazine of achievements | Not in the spec. On demand, after the website (Phase 6) |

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
| Front-end language | JavaScript with JSDoc (decision 26) |
| Mobile app | One Vidyamesh app, Android first (decision 27) |
| Hosting provider | Deferred until the system runs locally (decision 28) |
| Repository layout | One Laravel project, Vue in `resources/js` (decision 30) |
| Local file store | SeaweedFS through its S3 API; production uses any S3-compatible store (decision 58) |
| Push notifications | FCM HTTP v1 directly, no Firebase library (decision 67) |
| Live updates | Laravel Reverb, private channels per school and person (decision 68) |
| Document templates | Twig in its sandbox (decision 69); QR codes with `chillerlan/php-qrcode` (decision 70) |
