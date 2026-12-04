# 12 – Integration Plan

Phase 0 deliverable 12. Every outside service Vidyamesh talks to, the interface it sits behind, and when it is built.

## 1. Principles

1. **Every provider is behind a contract** in `backend/app/Integrations/<Kind>/Contracts`. Modules depend on the contract, never on a provider's SDK.
2. **Every contract has a Fake driver** that records calls and can simulate success, failure, delay, and duplicate webhooks. Local, CI, and staging use only fakes.
3. **Configuration is per school** where the account belongs to the school (gateway, DLT sender, WhatsApp number), and per platform where Vidyamesh owns the account (email, push). Credentials are encrypted and never returned by the API after saving.
4. **Outbound calls** have a timeout, limited retries with backoff, and a circuit breaker per provider and school.
5. **Inbound webhooks** arrive on `routes/public.php`, are verified by signature, stored raw before processing, de-duplicated by the provider's event ID, and processed on a queue. A webhook endpoint always answers quickly with 200 once the event is stored.
6. **Health and cost** of every integration are visible to the platform team: success rate, latency, and spend per school.

## 2. Summary

| Integration | Contract | First provider | Others planned | Account owner | Phase |
|---|---|---|---|---|---|
| Payments | `PaymentGateway` | Razorpay | Cashfree, PayU | School | 4a |
| SMS | `SmsProvider` | To be chosen (deferred) | — | School's DLT entity, platform's provider account | 1b (fake), 3a (real) |
| WhatsApp | `WhatsAppProvider` | To be chosen (deferred) | — | School's number, through the platform's provider account | 1b (fake), 3a (real) |
| Voice | `VoiceProvider` | To be chosen (deferred) | — | Platform | 3a |
| Email | Laravel mail | Amazon SES (Mumbai) | Any SMTP | Platform | 1b |
| Push | `PushProvider` | Firebase Cloud Messaging | — | Platform | 1b |
| PDF | `PdfRenderer` | Gotenberg (self-hosted) | — | Platform | 1b |
| Object storage | Laravel filesystem (S3) | DigitalOcean Spaces | AWS S3 | Platform | 1a |
| Virus scan | `FileScanner` | ClamAV (self-hosted) | — | Platform | 1b |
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

- **Money goes to the school.** Each school (and each legal entity within it) connects its own merchant account, or the platform uses the provider's split-settlement product. Vidyamesh never holds fee money.
- **Webhook URL** is per gateway account, so a signature is checked with that account's own secret.
- **Statuses** from all providers are mapped to one internal set: created, pending, success, failed, refunded.
- **Optional features** (UPI AutoPay, e-NACH mandates, virtual accounts, dynamic QR at the counter) are used only if `supports()` says the provider has them. Mandates and virtual accounts are built after the first go-live.
- **Bharat BillPay** listing is done through the gateway provider or a BBPS operating unit and is a later addition; the student ledger already exposes the "fetch dues" and "payment received" operations it needs.
- **Card data never touches Vidyamesh.** The provider's hosted checkout is used.

## 4. Messaging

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

- **SMS (DLT).** Each school is a registered entity on a DLT portal with its own sender ID and approved templates. Vidyamesh stores the entity ID, sender ID, and each template's DLT ID, and sends them with every message. A message whose text does not match its approved template is rejected by operators, so templates are edited only through the template manager, which keeps the variable positions intact.
- **WhatsApp.** Each school has its own WhatsApp Business number, onboarded under the platform's provider account. Only approved templates are sent. Replies from parents arrive by webhook and are shown in the school's inbox (Phase 3b); until then an automatic reply points parents to the app.
- **Voice.** Used as the last fallback and for parents marked "voice preferred". The message is short, in the guardian's language, and can ask the parent to press 1 to acknowledge.
- **Choosing providers** is deferred. The choice is needed before the first pilot school begins its registrations (document 16). Selection criteria: DLT and WhatsApp under one account, delivery receipts by webhook, per-message pricing in INR, Indian support, and an API for template submission.

## 5. Email and push

- **Email:** Amazon SES in the Mumbai region, with the platform's domain authenticated (SPF, DKIM, DMARC). Schools on a custom domain may add their own sending domain later. Bounces and complaints come back by webhook and mark the address invalid.
- **Push:** Firebase Cloud Messaging for Android, iOS (through APNs), and web push. Device tokens are stored per user device and removed when the provider reports them invalid. Push payloads carry no personal data beyond a title; the app fetches the content after it opens.

## 6. PDF, storage, and scanning

- **Gotenberg** runs as a private container. The contract takes HTML, CSS, paper settings, and returns a PDF. The image includes Noto fonts for Devanagari, Tamil, Telugu, Kannada, Malayalam, Bengali, and Gujarati.
- **Object storage** is used through the S3 API with path-style private buckets; switching provider is a configuration change.
- **ClamAV** scans each upload from a queued job. If the scanner is unavailable, files stay "pending" and visible only to the uploader; nothing is silently marked clean.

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
| Unit | Contract tests run against every driver, including the Fake, so all drivers behave the same |
| Feature | Fakes simulate: success, decline, timeout, duplicate webhook, webhook before the API response, wrong signature, out-of-order events |
| Sandbox | Each real provider's test mode is exercised by a scheduled CI job, not on every push |
| Production | A daily synthetic check per provider (a ₹1 test order created and cancelled; a message to a platform test number) |
