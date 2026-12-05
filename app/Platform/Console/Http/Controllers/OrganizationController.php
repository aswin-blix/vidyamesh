<?php

namespace App\Platform\Console\Http\Controllers;

use App\Platform\Audit\AuditLogger;
use App\Platform\Console\Actions\AddOrganizationHost;
use App\Platform\Console\Actions\ChangeOrganizationStatus;
use App\Platform\Console\Actions\ProvisionOrganization;
use App\Platform\Console\Actions\ProvisionSchool;
use App\Platform\Console\Domains\CustomDomains;
use App\Platform\Console\Http\Requests\ChangeStatusRequest;
use App\Platform\Console\Http\Requests\SaveOrganizationRequest;
use App\Platform\Console\Subscriptions\Subscriptions;
use App\Platform\Plans\Models\Plan;
use App\Platform\Plans\Models\Subscription;
use App\Platform\Tenancy\Enums\OrganizationStatus;
use App\Platform\Tenancy\Enums\OrganizationType;
use App\Platform\Tenancy\Enums\SchoolStatus;
use App\Platform\Tenancy\Exceptions\SlugNotAllowed;
use App\Platform\Tenancy\Models\Domain;
use App\Platform\Tenancy\Models\Organization;
use App\Platform\Tenancy\Models\School;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Organizations (trusts, societies, companies) and their schools, across the platform. */
class OrganizationController
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $status = OrganizationStatus::tryFrom((string) $request->query('status', ''));

        $page = Organization::on('platform')
            ->withCount('schools')
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes(mb_strtolower($search), '%_\\').'%';
                $query->where(fn ($q) => $q->whereLike('name', $like)->orWhereLike('slug', $like)
                    ->orWhereHas('schools', fn ($s) => $s->whereLike('name', $like)->orWhereLike('slug', $like)));
            })
            ->when($status !== null, fn ($query) => $query->where('status', $status?->value))
            ->orderBy('name')
            ->paginate(min(100, max(10, (int) $request->query('per_page', 25))));

        // The plan and status of each organization's newest subscription.
        $subscriptions = Subscription::on('platform')->with('plan')->whereIn('organization_id', collect($page->items())->pluck('id'))
            ->orderByDesc('id')->get()->unique('organization_id')->keyBy('organization_id');

        return response()->json([
            'data' => collect($page->items())->map(fn (Organization $o) => [...$this->summary($o), 'subscription' => self::subscriptionSummary($subscriptions->get($o->id))])->all(),
            'meta' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage()],
        ]);
    }

    public function store(SaveOrganizationRequest $request, ProvisionOrganization $organizations, ProvisionSchool $schools, AddOrganizationHost $hosts, Subscriptions $subscriptions): JsonResponse
    {
        /** @var array{name: string, slug: string, type: string, plan: string, billing_name?: ?string, billing_gstin?: ?string, billing_address?: ?string, school: array{name: string, slug: string, name_local?: ?string, affiliation_no?: ?string, udise_code?: ?string}} $data */
        $data = $request->validated();

        $plan = Plan::on('platform')->where('ulid', $data['plan'])->where('is_active', true)->first()
            ?? throw ValidationException::withMessages(['plan' => __('console.plans.unknown')]);

        $organization = DB::connection('platform')->transaction(function () use ($data, $organizations, $schools, $hosts) {
            try {
                $organization = $organizations->handle($data['name'], strtolower($data['slug']), OrganizationType::from($data['type']));
            } catch (SlugNotAllowed $e) {
                throw ValidationException::withMessages(['slug' => $this->slugMessage($e)]);
            }
            $organization->forceFill(array_intersect_key($data, array_flip(['billing_name', 'billing_gstin', 'billing_address'])))->save();
            $hosts->handle($organization);

            $school = $data['school'];
            try {
                $schools->handle($organization, $school['name'], strtolower($school['slug']), array_intersect_key($school, array_flip(['name_local', 'affiliation_no', 'udise_code'])), SchoolStatus::Setup);
            } catch (SlugNotAllowed $e) {
                throw ValidationException::withMessages(['school.slug' => $this->slugMessage($e)]);
            }

            return $organization;
        });

        $this->audit->record('organization.created', $organization, null, ['name' => $organization->name, 'slug' => $organization->slug, 'school' => $data['school']['slug']], label: $organization->name);
        $subscriptions->start($organization, $plan, null, null, __('console.subscriptions.reason_new_organization'));

        return response()->json(['data' => $this->detail($this->find($organization->ulid))], 201);
    }

    public function show(string $organization): JsonResponse
    {
        return response()->json(['data' => $this->detail($this->find($organization))]);
    }

    public function update(SaveOrganizationRequest $request, string $organization): JsonResponse
    {
        $row = $this->find($organization);
        $fields = ['name', 'type', 'billing_name', 'billing_gstin', 'billing_address'];
        $old = array_intersect_key($row->attributesToArray(), array_flip($fields));

        $row->forceFill(array_intersect_key($request->validated(), array_flip($fields)))->save();
        $new = array_intersect_key($row->attributesToArray(), array_flip($fields));
        $changed = array_keys(array_diff_assoc(array_map('strval', $new), array_map('strval', $old)));

        if ($changed !== []) {
            $this->audit->record('organization.updated', $row, array_intersect_key($old, array_flip($changed)), array_intersect_key($new, array_flip($changed)), label: $row->name);
        }

        return response()->json(['data' => $this->detail($row)]);
    }

    public function status(ChangeStatusRequest $request, string $organization, ChangeOrganizationStatus $change): JsonResponse
    {
        $row = $change->handle($this->find($organization), OrganizationStatus::from((string) $request->validated('status')), (string) $request->validated('reason'));

        return response()->json(['data' => $this->detail($row)]);
    }

    public static function find(string $ulid): Organization
    {
        return Organization::on('platform')->where('ulid', $ulid)->firstOrFail();
    }

    private function slugMessage(SlugNotAllowed $e): string
    {
        return str_contains($e->getMessage(), 'already in use') ? __('console.slug_taken') : __('console.slug_invalid');
    }

    /** @return array{plan: string, status: string}|null */
    private static function subscriptionSummary(?Subscription $subscription): ?array
    {
        return $subscription === null ? null : ['plan' => $subscription->plan->name, 'status' => $subscription->status->value];
    }

    /** @return array<string, mixed> */
    private function summary(Organization $organization): array
    {
        return [
            'id' => $organization->ulid,
            'name' => $organization->name,
            'slug' => $organization->slug,
            'type' => $organization->type->value,
            'status' => $organization->status->value,
            'schools' => (int) $organization->getAttribute('schools_count'),
            'created_at' => $organization->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function detail(Organization $organization): array
    {
        $domains = Domain::on('platform')->where('organization_id', $organization->id)->orderByDesc('is_primary')->orderBy('host')->get();
        $schools = School::on('platform')->where('organization_id', $organization->id)->orderBy('name')->get();

        return [
            ...$this->summary($organization),
            'schools' => $schools->count(),
            'billing_name' => $organization->billing_name,
            'billing_gstin' => $organization->billing_gstin,
            'billing_address' => $organization->billing_address,
            'approved_at' => $organization->approved_at?->toIso8601String(),
            'hosts' => $domains->whereNull('school_id')->pluck('host')->values()->all(),
            'school_list' => $schools->map(fn (School $school) => [
                ...SchoolController::present($school),
                'domains' => $domains->where('school_id', $school->id)->map(fn (Domain $d) => DomainController::present($d))->values()->all(),
            ])->all(),
            'domain_target' => CustomDomains::target(),
            'subscription' => self::subscriptionSummary(Subscription::on('platform')->with('plan')->where('organization_id', $organization->id)->orderByDesc('id')->first()),
        ];
    }
}
