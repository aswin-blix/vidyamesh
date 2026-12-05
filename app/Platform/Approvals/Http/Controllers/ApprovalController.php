<?php

namespace App\Platform\Approvals\Http\Controllers;

use App\Platform\Approvals\Approvals;
use App\Platform\Approvals\Enums\RequestStatus;
use App\Platform\Approvals\Http\Requests\DecideRequest;
use App\Platform\Approvals\Http\Requests\RejectRequest;
use App\Platform\Approvals\Http\Resources\ApprovalRequestResource;
use App\Platform\Approvals\Models\ApprovalRequest;
use App\Platform\Tenancy\Tenancy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** "My Approvals": one inbox across every module. */
class ApprovalController
{
    private const WITH = ['requester', 'currentRole', 'currentUser', 'escalatedTo'];

    public function __construct(private readonly Approvals $approvals, private readonly Tenancy $tenancy) {}

    /** box=waiting (for me to decide, the default), mine (I asked), decided (I decided). */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'box' => ['nullable', 'in:waiting,mine,decided'],
            'per_page' => ['nullable', 'in:25,50,100'],
        ]);
        $userId = $this->userId();

        $query = match ($request->query('box', 'waiting')) {
            'mine' => ApprovalRequest::query()->where('requested_by', $userId),
            'decided' => ApprovalRequest::query()->whereIn('id', fn ($ids) => $ids->select('approval_request_id')->from('approval_actions')->where('actor_id', $userId)),
            default => $this->approvals->waitingFor($userId),
        };

        $page = $query->with(self::WITH)->orderByDesc('requested_at')->orderByDesc('id')->paginate((int) $request->query('per_page', '25'));

        return ApprovalRequestResource::collection($page);
    }

    public function show(Request $request, ApprovalRequest $approval): ApprovalRequestResource
    {
        $this->authorizeView($request, $approval);

        return new ApprovalRequestResource($approval->load([...self::WITH, 'actions.actor', 'actions.onBehalfOf']));
    }

    public function approve(DecideRequest $request, ApprovalRequest $approval): JsonResponse
    {
        $this->authorizeView($request, $approval);
        $result = $this->approvals->approve($approval, $this->userId(), $request->input('comment'));

        return $this->respond($result);
    }

    public function reject(RejectRequest $request, ApprovalRequest $approval): JsonResponse
    {
        $this->authorizeView($request, $approval);

        return $this->respond($this->approvals->reject($approval, $this->userId(), (string) $request->input('comment')));
    }

    public function cancel(DecideRequest $request, ApprovalRequest $approval): JsonResponse
    {
        $this->authorizeView($request, $approval);

        return $this->respond($this->approvals->cancel($approval, $this->userId(), $request->input('comment')));
    }

    private function respond(ApprovalRequest $approval): JsonResponse
    {
        $resource = new ApprovalRequestResource($approval->load([...self::WITH, 'actions.actor', 'actions.onBehalfOf']));

        if ($approval->status === RequestStatus::Expired) {
            // Recorded as out of date; the module has been told. The person must ask again.
            return $resource->additional(['message' => __('approvals.out_of_date')])->response()->setStatusCode(409);
        }

        return $resource->response();
    }

    /** The requester, anyone who can decide it or has, and those who oversee workflows. Others get 404. */
    private function authorizeView(Request $request, ApprovalRequest $approval): void
    {
        $userId = $this->userId();

        $allowed = $approval->requested_by === $userId
            || $this->approvals->canAct($approval, $userId)
            || $approval->actions()->where(fn ($q) => $q->where('actor_id', $userId)->orWhere('on_behalf_of', $userId))->exists()
            || (bool) $request->user()?->can('approvals.workflow.view');

        abort_unless($allowed, 404);
    }

    /** Approvals live in a school; on other addresses there is nothing here. */
    private function userId(): int
    {
        $context = $this->tenancy->require();
        abort_unless($context->isSchool(), 404);

        return (int) $context->userId;
    }
}
