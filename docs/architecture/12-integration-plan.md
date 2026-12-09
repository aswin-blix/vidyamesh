# 12 – Integration Plan

Phase 0 deliverable 12. Every outside service Vidyamesh talks to, the interface it sits behind, and when it is built.

Updated 05/12/2026 to match decisions 6, 58, 59 and 65 to 68: the integrations built in Phase 1b live inside their platform engine, not in a separate `app/Integrations/` folder.

## 1. Principles

1. **Every provider is behind a contract.** Today each contract lives inside the platform engine that uses it: channel drivers in `app/Platform/Messaging/Contracts` and `Drivers`, the virus scanner in `app/Platform/Files/Scanning`, the Gotenberg client in `app/Platform/Documents/Rendering`, the DNS lookup in `app/Platform/Console/Domains`. Integrations that belong to no engine (payments, Tally, devices) get their own folder when they are built. Modules depend on the engine, never on a contract or a provider's SDK directly; no provider SDK has been added so far (FCM is called over HTTP, decision 67).
2. **Every contract has a fake or a safe local driver** that records calls and can simulate success, failure, delay, and duplicate webhooks. Local, CI, and staging use only fakes for paid channels; a fake is refused in production (decisions 6, 65). Where the real service runs cheaply in Docker (storage, PDF, email), local and tests use the real thing instead.
3. **Configuration is per school** where the account belongs to the school (gateway, DLT sender, WhatsApp number), and per platform where Vidyamesh owns the account (email, push). Credentials are encrypted and never returned by the API after saving.
4. **Outbound calls** have a timeout, limited retries with backoff, and a circuit breaker per provider and school.
5. **Inbound webhooks** arrive in `routes/api.php` (all routes are there for now, under `/api/v1`, outside the signed-in groups), are verified by signature, stored raw before processing, de-duplicated by the provider's event ID, and processed on a queue. A webhook endpoint always answers quickly with 200 once the event is stored.
6. **Health and cost** of every integration are visible to the platform team: success rate, latency, and spend per school.

## 2. Summary

| Integration | Contract | First provider | Others planned | Account owner | Phase |
|---|---|---|---|---|---|
| Payments | `PaymentGateway` | Razorpay | Cashfree, PayU | School | 4a |
| SMS | `ChannelDriver` (SMS) | To be chosen (deferred, decision 6); `fake` driver built | — | School's DLT entity, platform's provider account | 1b (fake, built), 3a (real) |
| WhatsApp | `ChannelDriver` (WhatsApp) | To be chosen (deferred); `fake` driver built | — | School's number, through the platform's provider account | 1b (fake, built), 3a (real) |
| Voice | `ChannelDriver` (voice) | To be chosen (deferred); `fake` driver built | — | Platform | 1b (fake, built), 3a (real) |
| Email | `EmailDriver` over Laravel mail | Mailpit locally; Amazon SES (Mumbai) planned | Any SMTP | Platform | 1b (built) |
| Push | `ChannelDriver` (`FcmDriver`) | Firebase Cloud Messaging HTTP v1, no library (decision 67); `fake` until a Firebase project exists | — | Platform | 1b (built) |
| Live updates | Laravel broadcasting | Laravel Reverb, self-hosted (decision 68) | — | Platform | 1b (built) |
| PDF | `Gotenberg` client class | Gotenberg 8 (self-hosted) | — | Platform | 1b (built) |
| Object storage | Laravel filesystem (S3), only through `FileStorage` | SeaweedFS locally and in tests (decision 58); DigitalOcean Spaces planned | AWS S3 | Platform | 1b (built) |
| Virus scan | `VirusScanner` | ClamAV (`clamd`, self-hosted); `skip` only in local and testing (decision 59) | — | Platform | 1b (built) |
| Custom domain check | `DnsLookup` | PHP's `dns_get_record` (decision 72) | — | Platform | 1b (built) |
| Accounting export | `LedgerExporter` | Tally (XML) | — | School | 4b |
| Book lookup | `BookCatalog` | Open Library | Google Books | Platform | 7 |
| Biometric / RFID | `AttendanceDevice` | By device brand | — | School | 8 |
| GPS | `VehicleTracker` | By provider | — | School | 9 |
| Video classes | Links only | Meet, Zoom, Teams | — | School | 3b |
| DigiLocker | `DocumentIssuer` | DigiLocker | — | School | 9 |
| AI | `AiProvider` | To be chosen | — | Platform, per-school opt-in | 9 |

## 3. Payments

```php
interface PaymentGateway
{
    public function createOrder(GatewayAccount $account, OrderRequest $request): GatewayOrder;
    public function fetchPayment(GatewayAccount $account, string $providerOrderId): PaymentStatus;
    public function verifyWebhook(GatewayAccount $account, Request $request): WebhookEvent;
    public function refund(GatewayAccount $account, string $providerPaymentId, Money $amount, string $reason): RefundResult;
    public function fetchSettlements(GatewayAccount $account, Carbon $date): SettlementReport;
    public function createPaymentLink(GatewayAccount $account, LinkRequest $request): PaymentLink;
    public function supports(GatewayFeature $feature): bool;   // upi_autopay, emandate, virtual_accounts, route, qr
}
```

- **Built so far (decision 124, M5 part A):** `App\Modules\Fees\Gateway\PaymentGateway`, with Razorpay called through Laravel's HTTP client (no provider package) and a `fake` stand-in that takes no money, allowed outside production (`GATEWAY_FAKE_ALLOWED`) for the demo and for trying the flow before a school's merchant account is approved. Only the keys check is built; orders, payments and webhooks come with part B, settlements with part C, refunds with M6. The interface above is the target.
- **Money goes to the school.** Each school (and each legal entity within it) connects its own merchant account, or the platform uses the provider's split-settlement product. Vidyamesh never holds fee money.
- **Webhook URL** is per gateway account, so a signature is checked with that account's own secret.
- **Statuses** from all providers are mapped to one internal set: created, pending, success, failed, refunded.
- **Optional features** (UPI AutoPay, e-NACH mandates, virtual accounts, dynamic QR at the counter) are used only if `supports()` says the provider has them. Mandates and virtual accounts are built after the first go-live.
- **Bharat BillPay** listing is done through the gateway provider or a BBPS operating unit and is a later addition; the student ledger already exposes the "fetch dues" and "payment received" operations it needs.
- **Card data never touches Vidyamesh.** The provider's hosted checkout is used.

## 4. Messaging

Every channel, including in-app, email and push, is a `ChannelDriver` (`app/Platform/Messaging/Contracts/ChannelDriver.php`): `channel()`, `provider()`, and `send(OutgoingMessage): SendResult`. `SendResult` says whether the provider accepted the message, its reference, units, whether it is already delivered, and whether the address is invalid. `ChannelDrivers` picks the driver per channel from `config/messaging.php`; tests swap one in with `ChannelDrivers::use()`. Delivery receipts come back through `DeliveryReceipts::record()`; a receipt that does not arrive in the channel's wait counts as a failure (decision 65).

Only the messaging pipeline calls a driver. Sign-in messages (one-time codes, password reset) use the same drivers outside the school pipeline, paid by the platform (decision 66).

SMS, WhatsApp and voice have only the `fake` driver today. It records the message and simulates receipts (a number ending in 0000 is invalid, one ending in 1111 never gets a receipt). When a provider is chosen, its driver implements `ChannelDriver`, and the provider-specific operations below are added beside it, with the webhook endpoints:

```php
interface SmsProvider
{
    public function send(SmsMessage $message): SendResult;          // includes DLT entity, sender, template ID
    public function parseDeliveryReceipt(Request $request): DeliveryReceipt;
    public function balance(): ?Credits;
}

interface WhatsAppProvider
{
    public function sendTemplate(WhatsAppTemplateMessage $message): SendResult;
    public function submitTemplate(TemplateDefinition $template): TemplateSubmission;
    public function templateStatus(string $name, string $language): TemplateStatus;
    public function parseWebhook(Request $request): WhatsAppEvent;   // delivered, read, failed, inbound reply
}

interface VoiceProvider
{
    public function call(VoiceCall $call): SendResult;               // recorded audio or text-to-speech in the guardian's language
    public function parseCallback(Request $request): CallResult;     // answered, duration, key pressed
}
```

- **SMS (DLT).** Each school is a registered entity on a DLT portal with its own sender ID and approved templates. Vidyamesh stores the entity ID, sender ID, and each template's DLT ID (per channel and language in `message_templates`, decision 65), and sends them with every message. A paid channel is used only with an approved school template. A message whose text does not match its approved template is rejected by operators, so templates are edited only through the template manager, which keeps the variable positions intact.
- **WhatsApp.** Each school has its own WhatsApp Business number, onboarded under the platform's provider account. Only approved templates are sent. Replies from parents arrive by webhook and are shown in the school's inbox (Phase 3b); until then an automatic reply points parents to the app.
- **Voice.** Used as the last fallback and for parents marked "voice preferred". The message is short, in the guardian's language, and can ask the parent to press 1 to acknowledge.
- **Choosing providers** is deferred. The choice is needed before the first pilot school begins its registrations (document 16). Selection criteria: DLT and WhatsApp under one account, delivery receipts by webhook, per-message pricing in INR, Indian support, and an API for template submission.

## 5. Email and push

- **Email:** Amazon SES in the Mumbai region, with the platform's domain authenticated (SPF, DKIM, DMARC). Schools on a custom domain may add their own sending domain later. Bounces and complaints come back by webhook and mark the address invalid.
- **Push:** Firebase Cloud Messaging's HTTP v1 API, called directly: the service account's key signs a short JWT with PHP's `openssl`, exchanged for an access token cached for 55 minutes (decision 67). It covers Android, iOS (through APNs), and web push. Tokens are kept in `user_devices.push_token`, set only through `DeviceRegistry`, and cleared when FCM reports them unregistered. A push carries the in-app subject and body, and the IDs the app needs to open the record. The `fake` push driver stays the default until the platform's Firebase project exists.
- **Live updates:** Laravel Reverb runs beside the app. Channels are private and named by school and user (`school.{school}.user.{user}`), authorised only for the request's own tenant and signed-in person; only IDs are broadcast (decision 68).

## 6. PDF, storage, and scanning

- **Gotenberg 8** runs as a private container (`gotenberg/gotenberg:8.40.0` locally). The client takes HTML, CSS, paper settings and language, and returns a PDF. It runs with JavaScript off and Chromium allowed to load nothing from the network; images are put into the page as data (decision 71). The stock image carries Noto fonts for the Indian scripts; tests check which fonts each PDF embedded.
- **Object storage** is used through the S3 API with path-style private buckets, and only through `FileStorage`. Local development and tests use SeaweedFS on port 58333 (decision 58); production can use DigitalOcean Spaces or AWS S3 with a configuration change. Browser uploads need the bucket's CORS rules to list every school address, including verified custom domains (decision 60).
- **ClamAV** (`clamd`, INSTREAM over TCP) scans each upload from a queued job, behind the `VirusScanner` contract. If the scanner is unavailable, files stay "pending" and visible only to the uploader; nothing is silently marked clean. The `skip` driver marks files clean without scanning and is refused outside `local` and `testing` (decision 59).

## 7. Tally export

- Exports vouchers for a date range as Tally-importable XML, with ledger names mapped from the chart of accounts.
- One-way and repeatable: each export records what it contained, and an entry already exported is flagged so the accountant does not import it twice.
- The mapping screen lets the school's auditor match Vidyamesh accounts to their existing Tally ledgers.

## 8. Devices

```php
interface AttendanceDevice
{
    public function parsePush(Request $request): array;        // punches pushed by the device or its cloud
    public function pull(Device $device, Carbon $since): array; // or fetched on a schedule
}

interface VehicleTracker
{
    public function positions(array $vehicleRefs): array;
    public function parseWebhook(Request $request): array;      // location or geofence events
}
```

- **Biometric and RFID:** devices differ by brand; most can push punches to a URL or expose them through the maker's cloud. An adapter per brand turns punches into one internal format: device, person reference, time, direction. Where a device can only be reached on the school's local network, a small relay program at the school forwards punches; this is decided per device at onboarding.
- **GPS:** an adapter per provider. Positions are kept for a short time only and shown to parents of children allocated to that bus, with consent (compliance register, document 15).

## 9. Government and board systems

No government portal offers an open API for schools to write to. Integration is by **export files in the layout each portal accepts**:

| System | What Vidyamesh produces | Phase |
|---|---|---|
| UDISE+ | Student and school data sheets in the UDISE+ column layout | 2 |
| Tamil Nadu EMIS | Student lists and transfer details in the order EMIS screens ask for them | 2 |
| CBSE registration and LOC (Classes 9–12) | Candidate data in the board's upload format | 5 |
| State board nominal roll (Classes 10 and 12) | Nominal roll in the directorate's format | 5 |
| RTE reimbursement | Claim statement per the state's format | 4a |

Formats change each year. Each export is a small class with a version, so a new year's layout is added without touching the module.

## 10. Outbound integrations for schools (Phase 9)

- A public REST API with per-school API clients, scoped permissions, and rate limits.
- Webhooks that schools subscribe to (student admitted, payment received, attendance marked), signed, with retries and a delivery log.

## 11. Testing integrations

| Level | How |
|---|---|
| Unit | Contract tests run against every driver, including the Fake, so all drivers behave the same. Tests swap a recording driver in with `ChannelDrivers::use()` |
| Feature | Fakes simulate: success, decline, timeout, duplicate webhook, webhook before the API response, wrong signature, out-of-order events. Storage and PDF tests use the real SeaweedFS bucket `vidyamesh-test` and the real Gotenberg (`docker compose up -d --wait`) |
| Sandbox | Each real provider's test mode is exercised by a scheduled CI job, not on every push |
| Production | A daily synthetic check per provider (a ₹1 test order created and cancelled; a message to a platform test number) |
