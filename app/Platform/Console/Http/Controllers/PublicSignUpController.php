<?php

namespace App\Platform\Console\Http\Controllers;

use App\Platform\Console\Http\Requests\SignUpDetailsRequest;
use App\Platform\Console\SignUps\Enums\Board;
use App\Platform\Console\SignUps\Enums\DocumentKind;
use App\Platform\Console\SignUps\Enums\SignUpStatus;
use App\Platform\Console\SignUps\Models\SignUp;
use App\Platform\Console\SignUps\Models\SignUpDocument;
use App\Platform\Console\SignUps\SignUps;
use App\Platform\Plans\Models\Plan;
use App\Platform\Tenancy\Enums\OrganizationType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The public sign-up on the app address (decision 74). Everything after the first form needs
 * the private link's key, sent in the X-Signup-Key header.
 */
class PublicSignUpController
{
    public const KEY_HEADER = 'X-Signup-Key';

    public function __construct(private readonly SignUps $signUps) {}

    /** What the form offers: plans on sale, boards and kinds of organization. */
    public function options(): JsonResponse
    {
        return response()->json(['data' => [
            'plans' => Plan::on('platform')->where('is_active', true)->orderBy('price')->get()->map(fn (Plan $plan) => [
                'id' => $plan->ulid,
                'name' => $plan->name,
                'description' => $plan->description,
                'price' => $plan->price,
                'billing_unit' => $plan->billing_unit->value,
                'trial_days' => $plan->trial_days,
            ])->all(),
            'boards' => array_map(fn (Board $b) => $b->value, Board::cases()),
            'organization_types' => array_map(fn (OrganizationType $t) => $t->value, OrganizationType::cases()),
            'documents' => array_map(fn (DocumentKind $k) => $k->value, DocumentKind::cases()),
            'max_bytes' => DocumentKind::MAX_BYTES,
        ]]);
    }

    public function store(SignUpDetailsRequest $request): JsonResponse
    {
        $data = $request->validated();
        $this->signUps->checkAddress((string) $data['slug'], 'slug');

        $this->signUps->start($data, $this->plan($data['plan'] ?? null), (string) $data['contact_email'], (string) $request->ip());

        // The same reply whether this email was new or already had a sign-up.
        return response()->json(['data' => ['sent_to' => strtolower((string) $data['contact_email'])]], 202);
    }

    public function show(Request $request, string $signUp): JsonResponse
    {
        return response()->json(['data' => $this->present($this->open($request, $signUp))]);
    }

    public function update(SignUpDetailsRequest $request, string $signUp): JsonResponse
    {
        $row = $this->open($request, $signUp);
        $data = $request->validated();

        if ($data['slug'] !== $row->slug) {
            $this->signUps->checkAddress((string) $data['slug'], 'slug');
        }

        return response()->json(['data' => $this->present($this->signUps->update($row, $data, $this->plan($data['plan'] ?? null)))]);
    }

    public function sendCode(Request $request, string $signUp): JsonResponse
    {
        $this->signUps->sendMobileCode($this->open($request, $signUp), (string) $request->ip());

        return response()->json(['data' => ['sent' => true]]);
    }

    public function verifyCode(Request $request, string $signUp): JsonResponse
    {
        $row = $this->open($request, $signUp);
        $code = $request->validate(['code' => ['required', 'string', 'regex:/^[0-9]{6}$/']])['code'];

        return response()->json(['data' => $this->present($this->signUps->verifyMobile($row, (string) $code))]);
    }

    public function startDocument(Request $request, string $signUp): JsonResponse
    {
        $row = $this->open($request, $signUp);
        $data = $request->validate([
            'kind' => ['required', Rule::enum(DocumentKind::class)],
            'name' => ['required', 'string', 'max:200'],
            'size' => ['required', 'integer', 'min:1'],
            'type' => ['required', 'string', 'max:100'],
        ]);

        $started = $this->signUps->startDocument($row, DocumentKind::from((string) $data['kind']), (string) $data['name'], (int) $data['size'], (string) $data['type']);

        return response()->json([
            'data' => self::presentDocument($started['document']),
            'upload' => ['url' => $started['url'], 'headers' => $started['headers'], 'expires_at' => $started['expires_at']->toIso8601String()],
        ], 201);
    }

    public function confirmDocument(Request $request, string $signUp, string $document): JsonResponse
    {
        $row = $this->open($request, $signUp);

        return response()->json(['data' => self::presentDocument($this->signUps->confirmDocument($row, $this->document($row, $document)))]);
    }

    public function downloadDocument(Request $request, string $signUp, string $document): JsonResponse
    {
        $row = $this->open($request, $signUp);

        return response()->json(['data' => ['url' => $this->signUps->documentUrl($this->document($row, $document))]]);
    }

    public function submit(Request $request, string $signUp): JsonResponse
    {
        return response()->json(['data' => $this->present($this->signUps->submit($this->open($request, $signUp)))]);
    }

    private function open(Request $request, string $signUp): SignUp
    {
        return $this->signUps->open($signUp, (string) $request->header(self::KEY_HEADER, ''));
    }

    private function document(SignUp $signUp, string $ulid): SignUpDocument
    {
        return $signUp->documents()->where('ulid', $ulid)->firstOrFail();
    }

    private function plan(mixed $ulid): ?Plan
    {
        if ($ulid === null || $ulid === '') {
            return null;
        }

        return Plan::on('platform')->where('ulid', $ulid)->where('is_active', true)->first()
            ?? throw ValidationException::withMessages(['plan' => __('console.plans.unknown')]);
    }

    /** @return array<string, mixed> */
    private function present(SignUp $signUp): array
    {
        $signUp->loadMissing('plan');

        return [
            'id' => $signUp->ulid,
            'status' => $signUp->status->value,
            ...array_map(fn ($value) => $value instanceof \BackedEnum ? $value->value : $value, $signUp->only(SignUps::DETAILS)),
            'contact_email' => $signUp->contact_email,
            'plan' => $signUp->plan?->ulid,
            'email_verified' => $signUp->email_verified_at !== null,
            'mobile_verified' => $signUp->mobile_verified_at !== null,
            'submitted_at' => $signUp->submitted_at?->toIso8601String(),
            'review_note' => $signUp->status === SignUpStatus::ChangesRequested || $signUp->status === SignUpStatus::Rejected ? $signUp->review_note : null,
            'documents' => $signUp->currentDocuments()->orderBy('id')->get()->map(fn (SignUpDocument $d) => self::presentDocument($d))->all(),
            'missing' => $this->signUps->missing($signUp),
        ];
    }

    /** @return array<string, mixed> */
    public static function presentDocument(SignUpDocument $document): array
    {
        return [
            'id' => $document->ulid,
            'kind' => $document->kind->value,
            'name' => $document->original_name,
            'type' => $document->mime,
            'size' => $document->size_bytes,
            'scan_status' => $document->scan_status->value,
            'uploaded_at' => $document->uploaded_at?->toIso8601String(),
        ];
    }
}
