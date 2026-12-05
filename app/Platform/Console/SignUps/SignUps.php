<?php

namespace App\Platform\Console\SignUps;

use App\Platform\Audit\AuditLogger;
use App\Platform\Console\Actions\AddOrganizationHost;
use App\Platform\Console\Actions\AssignRoles;
use App\Platform\Console\Actions\ProvisionOrganization;
use App\Platform\Console\Actions\ProvisionSchool;
use App\Platform\Console\Implementation\ImplementationTracker;
use App\Platform\Console\SignUps\Enums\DocumentKind;
use App\Platform\Console\SignUps\Enums\SignUpStatus;
use App\Platform\Console\SignUps\Jobs\ScanSignUpDocument;
use App\Platform\Console\SignUps\Mail\SignUpChangesMail;
use App\Platform\Console\SignUps\Mail\SignUpLinkMail;
use App\Platform\Console\SignUps\Mail\SignUpRejectedMail;
use App\Platform\Console\SignUps\Models\SignUp;
use App\Platform\Console\SignUps\Models\SignUpDocument;
use App\Platform\Console\Subscriptions\Subscriptions;
use App\Platform\Files\Enums\ScanStatus;
use App\Platform\Files\FileCategory;
use App\Platform\Files\FileStorage;
use App\Platform\Identity\Enums\MemberType;
use App\Platform\Identity\Models\User;
use App\Platform\Identity\Services\OneTimeCodes;
use App\Platform\Identity\Services\PasswordResets;
use App\Platform\Identity\Store\UserDirectory;
use App\Platform\Plans\Models\Plan;
use App\Platform\Tenancy\Enums\SchoolStatus;
use App\Platform\Tenancy\Exceptions\SlugNotAllowed;
use App\Platform\Tenancy\Models\Organization;
use App\Platform\Tenancy\Models\School;
use App\Platform\Tenancy\Models\State;
use App\Platform\Tenancy\Support\SlugGuard;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Sign-up, verification and approval (decision 72, part C; decision 74).
 *
 * A school fills in the public form; the private link emailed to the contact person proves the
 * address and is their way back. They confirm the mobile number, upload three documents and
 * send the sign-up for review. Staff approve it (the organization, school and first
 * administrator are created and the trial starts), ask for changes, or reject it.
 */
final class SignUps
{
    public const OTP_PURPOSE = 'sign-up';

    /** Details the applicant can change until the sign-up is sent. The email is fixed: the link went there. */
    public const DETAILS = [
        'organization_name', 'organization_type', 'school_name', 'board', 'affiliation_no', 'udise_code',
        'address', 'city', 'state', 'pin_code', 'slug', 'contact_name', 'contact_designation', 'contact_mobile', 'locale',
    ];

    public function __construct(
        private readonly FileStorage $files,
        private readonly OneTimeCodes $codes,
        private readonly AuditLogger $audit,
        private readonly Tenancy $tenancy,
    ) {}

    public static function documentCategory(): FileCategory
    {
        return new FileCategory('signup_document', [
            'application/pdf' => ['pdf'],
            'image/jpeg' => ['jpg', 'jpeg'],
            'image/png' => ['png'],
        ], DocumentKind::MAX_BYTES);
    }

    /*
    |--------------------------------------------------------------------------
    | The applicant
    |--------------------------------------------------------------------------
    */

    /**
     * A new sign-up, or, if this email already has an open one, a fresh link to it. The reply to
     * the browser is the same either way.
     *
     * @param  array<string, mixed>  $details
     */
    public function start(array $details, ?Plan $plan, string $email, string $ip): void
    {
        $email = strtolower(trim($email));
        $open = SignUp::query()->where('contact_email', $email)
            ->whereNotIn('status', [SignUpStatus::Approved->value, SignUpStatus::Rejected->value])->first();

        if ($open !== null) {
            $this->sendLink($open, SignUpLinkMail::class);

            return;
        }

        $signUp = new SignUp;
        $signUp->forceFill([
            ...array_intersect_key($details, array_flip(self::DETAILS)),
            'contact_email' => $email,
            'plan_id' => $plan?->id,
            'status' => SignUpStatus::EmailPending,
            'key_hash' => hash('sha256', Str::random(40)),
            'ip' => $ip,
        ])->save();

        $this->sendLink($signUp, SignUpLinkMail::class);
    }

    /** The sign-up the private link leads to. Opening it proves the email address. */
    public function open(string $ulid, string $key): SignUp
    {
        $signUp = SignUp::query()->where('ulid', $ulid)->first();

        if ($signUp === null || $key === '' || ! hash_equals($signUp->key_hash, hash('sha256', $key))) {
            abort(404);
        }

        if ($signUp->status === SignUpStatus::EmailPending) {
            $signUp->forceFill(['status' => SignUpStatus::Draft, 'email_verified_at' => CarbonImmutable::now('UTC')])->save();
        }

        return $signUp;
    }

    /** @param array<string, mixed> $details */
    public function update(SignUp $signUp, array $details, ?Plan $plan): SignUp
    {
        $this->expectEditable($signUp);

        $signUp->forceFill([...array_intersect_key($details, array_flip(self::DETAILS)), 'plan_id' => $plan?->id]);

        // A new number has to be confirmed again.
        if ($signUp->isDirty('contact_mobile')) {
            $signUp->mobile_verified_at = null;
        }

        $signUp->save();

        return $signUp;
    }

    public function sendMobileCode(SignUp $signUp, string $ip): void
    {
        $this->expectEditable($signUp);
        $this->codes->request($signUp->contact_mobile, $ip, 'signup', true, self::OTP_PURPOSE);
    }

    public function verifyMobile(SignUp $signUp, string $code): SignUp
    {
        $this->expectEditable($signUp);

        if (! $this->codes->verify($signUp->contact_mobile, $code, self::OTP_PURPOSE)) {
            throw ValidationException::withMessages(['code' => __('signups.code_wrong')]);
        }

        $signUp->forceFill(['mobile_verified_at' => CarbonImmutable::now('UTC')])->save();

        return $signUp;
    }

    /** @return array{document: SignUpDocument, url: string, headers: array<string, string>, expires_at: CarbonImmutable} */
    public function startDocument(SignUp $signUp, DocumentKind $kind, string $name, int $size, string $mime): array
    {
        $this->expectEditable($signUp);
        $category = self::documentCategory();

        if (! $category->allows($mime) || ! $category->allowsName($mime, $name)) {
            throw ValidationException::withMessages(['file' => __('files.wrong_type')]);
        }

        if ($size > $category->maxBytes) {
            throw ValidationException::withMessages(['file' => __('files.too_large', ['size' => '5 MB'])]);
        }

        // Started and never finished uploads are few; more than this is someone misusing the link.
        if ($signUp->documents()->count() >= 30) {
            throw ValidationException::withMessages(['file' => __('signups.too_many_files')]);
        }

        $upload = $this->files->startLooseUpload('signups', $signUp->ulid, $mime, $size);

        $document = new SignUpDocument;
        $document->forceFill([
            'signup_id' => $signUp->id,
            'kind' => $kind,
            'path' => $upload['path'],
            'original_name' => $this->files->cleanName($name),
            'scan_status' => ScanStatus::Pending,
        ])->save();

        return ['document' => $document, 'url' => $upload['url'], 'headers' => $upload['headers'], 'expires_at' => $upload['expires_at']];
    }

    public function confirmDocument(SignUp $signUp, SignUpDocument $document): SignUpDocument
    {
        $this->expectEditable($signUp);

        if ($document->uploaded_at !== null) {
            return $document;
        }

        try {
            $checked = $this->files->confirmLoose(self::documentCategory(), $document->path, $document->original_name);
        } catch (ValidationException $e) {
            $document->delete();

            throw $e;
        }

        DB::connection('platform')->transaction(function () use ($signUp, $document, $checked) {
            $now = CarbonImmutable::now('UTC');
            // The new document takes the place of the one before it, which is kept for the record.
            $signUp->documents()->where('kind', $document->kind->value)->whereKeyNot($document->id)
                ->whereNull('replaced_at')->whereNotNull('uploaded_at')->update(['replaced_at' => $now]);

            $document->forceFill([
                'mime' => $checked['mime'],
                'size_bytes' => $checked['size'],
                'checksum' => $checked['checksum'],
                'uploaded_at' => $now,
            ])->save();
        });

        ScanSignUpDocument::dispatch($document->id);

        return $document->refresh();
    }

    /** Run by the ScanSignUpDocument job. */
    public function scan(SignUpDocument $document): void
    {
        if ($document->uploaded_at === null || $document->scan_status !== ScanStatus::Pending) {
            return;
        }

        $clean = $this->files->scanLoose($document->path);
        $document->forceFill(['scan_status' => $clean ? ScanStatus::Clean : ScanStatus::Infected, 'scanned_at' => CarbonImmutable::now('UTC')])->save();
    }

    /**
     * What still stands between this sign-up and review: email, mobile, document_{kind}.
     *
     * @return list<string>
     */
    public function missing(SignUp $signUp): array
    {
        $missing = [];

        if ($signUp->email_verified_at === null) {
            $missing[] = 'email';
        }

        if ($signUp->mobile_verified_at === null) {
            $missing[] = 'mobile';
        }

        $kinds = $signUp->currentDocuments()->where('scan_status', '<>', ScanStatus::Infected->value)->pluck('kind')
            ->map(fn ($kind) => $kind instanceof DocumentKind ? $kind->value : (string) $kind)->all();

        foreach (DocumentKind::cases() as $kind) {
            if (! in_array($kind->value, $kinds, true)) {
                $missing[] = 'document_'.$kind->value;
            }
        }

        return $missing;
    }

    public function submit(SignUp $signUp): SignUp
    {
        $this->expectEditable($signUp);

        if ($this->missing($signUp) !== []) {
            throw ValidationException::withMessages(['signup' => __('signups.incomplete')]);
        }

        $this->checkAddress($signUp->slug, 'slug');

        $again = $signUp->status === SignUpStatus::ChangesRequested;
        $signUp->forceFill(['status' => SignUpStatus::Submitted, 'submitted_at' => CarbonImmutable::now('UTC')])->save();

        $this->inPlatform(fn () => $this->audit->record($again ? 'signup.resubmitted' : 'signup.submitted', $signUp, null,
            ['organization' => $signUp->organization_name, 'school' => $signUp->school_name, 'email' => $signUp->contact_email], label: $signUp->organization_name));

        return $signUp;
    }

    /*
    |--------------------------------------------------------------------------
    | Vidyamesh staff
    |--------------------------------------------------------------------------
    */

    /**
     * Create the organization, its first school and its first administrator, then start the trial.
     *
     * @return array{organization: Organization, school: School, user: User}
     */
    public function approve(SignUp $signUp, Plan $plan, string $organizationSlug, string $schoolSlug, int $staffUserId): array
    {
        $this->expectAwaitingReview($signUp);

        if (! $plan->is_active) {
            throw ValidationException::withMessages(['plan' => __('console.plans.retired')]);
        }

        if ($organizationSlug === $schoolSlug) {
            throw ValidationException::withMessages(['organization_slug' => __('signups.same_address')]);
        }

        if ($this->missing($signUp) !== []) {
            throw ValidationException::withMessages(['signup' => __('signups.incomplete')]);
        }

        $users = app(UserDirectory::class);
        $roles = app(AssignRoles::class);

        $created = DB::connection('platform')->transaction(function () use ($signUp, $organizationSlug, $schoolSlug, $staffUserId, $users, $roles) {
            // Lock the row: two staff pressing Approve at once must not make two organizations.
            $locked = SignUp::query()->whereKey($signUp->id)->lockForUpdate()->firstOrFail();
            $this->expectAwaitingReview($locked);

            try {
                $organization = app(ProvisionOrganization::class)->handle($signUp->organization_name, $organizationSlug, $signUp->organization_type);
            } catch (SlugNotAllowed $e) {
                throw ValidationException::withMessages(['organization_slug' => self::slugMessage($e)]);
            }

            app(AddOrganizationHost::class)->handle($organization);

            try {
                $school = app(ProvisionSchool::class)->handle($organization, $signUp->school_name, $schoolSlug, [
                    'affiliation_no' => $signUp->affiliation_no,
                    'udise_code' => $signUp->udise_code,
                    'board' => $signUp->board,
                    'address' => $signUp->address,
                    'city' => $signUp->city,
                    // The form asks for the state as text; it is kept when it names one on the list.
                    'state_id' => State::on('platform')->get()->first(fn (State $state) => mb_strtolower($state->name) === mb_strtolower(trim($signUp->state)))?->id,
                    'pin_code' => $signUp->pin_code,
                ], SchoolStatus::Setup);
            } catch (SlugNotAllowed $e) {
                throw ValidationException::withMessages(['school_slug' => self::slugMessage($e)]);
            }

            // The sign-up was the first three items of the go-live checklist (decision 75).
            app(ImplementationTracker::class)->markSignUpDone($school);

            // The contact person may already use Vidyamesh elsewhere: same email, or same mobile.
            $user = $users->findByLogin($signUp->contact_email)
                ?? $users->findByLogin($signUp->contact_mobile)
                ?? $users->create($signUp->contact_name, $signUp->contact_mobile, $signUp->contact_email);

            $roles->handle($users->grant($user, MemberType::Organization, $organization), ['group_admin']);
            $roles->handle($users->grant($user, MemberType::Staff, $organization, $school), ['school_admin']);

            $locked->forceFill([
                'status' => SignUpStatus::Approved,
                'organization_id' => $organization->id,
                'decided_at' => CarbonImmutable::now('UTC'),
                'decided_by' => $staffUserId,
                'review_note' => null,
            ])->save();

            return ['organization' => $organization, 'school' => $school, 'user' => $user, 'signUp' => $locked];
        });

        $organization = $created['organization'];
        $reason = __('signups.reason_approved');

        $this->audit->record('organization.created', $organization, null, ['name' => $organization->name, 'slug' => $organization->slug, 'school' => $schoolSlug, 'signup' => $signUp->ulid], $reason, label: $organization->name);
        $this->audit->record('signup.approved', $created['signUp'], ['status' => SignUpStatus::Submitted->value], ['status' => SignUpStatus::Approved->value, 'organization' => $organization->slug, 'plan' => $plan->code], label: $signUp->organization_name);

        app(Subscriptions::class)->start($organization, $plan, null, null, $reason);

        app(PasswordResets::class)->sendWelcome($created['user'], $schoolSlug.'.'.config('tenancy.base_domain'), $created['school']->name);

        $signUp->refresh();

        return ['organization' => $organization, 'school' => $created['school'], 'user' => $created['user']];
    }

    public function requestChanges(SignUp $signUp, string $note, int $staffUserId): SignUp
    {
        $this->expectAwaitingReview($signUp);

        $signUp->forceFill([
            'status' => SignUpStatus::ChangesRequested,
            'review_note' => $note,
            'decided_by' => $staffUserId,
            'decided_at' => CarbonImmutable::now('UTC'),
        ])->save();

        $this->audit->record('signup.changes_requested', $signUp, ['status' => SignUpStatus::Submitted->value], ['status' => $signUp->status->value], $note, label: $signUp->organization_name);
        $this->sendLink($signUp, SignUpChangesMail::class);

        return $signUp;
    }

    public function reject(SignUp $signUp, string $reason, int $staffUserId): SignUp
    {
        $this->expectAwaitingReview($signUp);

        $signUp->forceFill([
            'status' => SignUpStatus::Rejected,
            'review_note' => $reason,
            'decided_by' => $staffUserId,
            'decided_at' => CarbonImmutable::now('UTC'),
        ])->save();

        $this->audit->record('signup.rejected', $signUp, ['status' => SignUpStatus::Submitted->value], ['status' => $signUp->status->value], $reason, label: $signUp->organization_name);
        Mail::to($signUp->contact_email)->send(new SignUpRejectedMail($signUp->contact_name, $signUp->organization_name, $reason));

        return $signUp;
    }

    public function documentUrl(SignUpDocument $document): string
    {
        if ($document->uploaded_at === null || $document->scan_status === ScanStatus::Infected) {
            abort(404);
        }

        return $this->files->looseDownloadUrl($document->path, (string) $document->mime, $document->original_name)['url'];
    }

    /**
     * Delete sign-ups nobody finished: an email never confirmed after 7 days, a draft never sent
     * after 60. Their documents go too. Also uploads started and never finished.
     *
     * @return array{signups: int, uploads: int}
     */
    public function prune(CarbonImmutable $now): array
    {
        $signups = 0;
        $uploads = 0;

        SignUp::query()
            ->where(fn ($q) => $q->where('status', SignUpStatus::EmailPending->value)->where('created_at', '<', $now->subDays(7)))
            ->orWhere(fn ($q) => $q->where('status', SignUpStatus::Draft->value)->where('updated_at', '<', $now->subDays(60)))
            ->orderBy('id')->each(function (SignUp $signUp) use (&$signups) {
                $signUp->documents()->each(fn (SignUpDocument $document) => $this->files->deleteLoose($document->path));
                $signUp->delete();
                $signups++;
            });

        SignUpDocument::query()->whereNull('uploaded_at')->where('created_at', '<', $now->subDay())
            ->orderBy('id')->each(function (SignUpDocument $document) use (&$uploads) {
                $this->files->deleteLoose($document->path);
                $document->delete();
                $uploads++;
            });

        return ['signups' => $signups, 'uploads' => $uploads];
    }

    /** The wished address must be well formed and free. Another sign-up asking for it does not take it. */
    public function checkAddress(string $slug, string $field): void
    {
        try {
            SlugGuard::check($slug);
        } catch (SlugNotAllowed $e) {
            throw ValidationException::withMessages([$field => self::slugMessage($e)]);
        }

        if (Organization::on('platform')->where('slug', $slug)->exists() || School::on('platform')->where('slug', $slug)->exists()) {
            throw ValidationException::withMessages([$field => __('console.slug_taken')]);
        }
    }

    /** The private link. Every email carries a fresh one, and the one before stops working. */
    public static function link(SignUp $signUp, string $key): string
    {
        $host = config('identity.app_subdomain').'.'.config('tenancy.base_domain');
        $port = in_array(request()->getPort(), [80, 443], true) ? '' : ':'.request()->getPort();

        return request()->getScheme().'://'.$host.$port.'/sign-up/'.$signUp->ulid.'#'.$key;
    }

    /** @param class-string<SignUpLinkMail|SignUpChangesMail> $mail */
    private function sendLink(SignUp $signUp, string $mail): void
    {
        $key = Str::random(40);
        $signUp->forceFill(['key_hash' => hash('sha256', $key)])->save();

        Mail::to($signUp->contact_email)->send(new $mail($signUp->contact_name, $signUp->organization_name, self::link($signUp, $key), (string) $signUp->review_note));
    }

    private function expectEditable(SignUp $signUp): void
    {
        if (! $signUp->status->isEditable()) {
            throw ValidationException::withMessages(['signup' => __('signups.not_editable')]);
        }
    }

    private function expectAwaitingReview(SignUp $signUp): void
    {
        if (! $signUp->status->isAwaitingReview()) {
            throw ValidationException::withMessages(['signup' => __('signups.not_awaiting_review')]);
        }
    }

    private static function slugMessage(SlugNotAllowed $e): string
    {
        return str_contains($e->getMessage(), 'already in use') ? __('console.slug_taken') : __('console.slug_invalid');
    }

    /**
     * The applicant is nobody's user: their steps are written to the platform audit log with no person.
     *
     * @param  \Closure(): mixed  $callback
     */
    private function inPlatform(\Closure $callback): void
    {
        if ($this->tenancy->current() === null) {
            $this->tenancy->run(TenantContext::platform(), $callback);

            return;
        }

        $callback();
    }
}
