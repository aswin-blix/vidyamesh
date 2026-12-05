<?php

namespace App\Platform\Messaging\Http\Controllers;

use App\Platform\Messaging\Http\Resources\NotificationResource;
use App\Platform\Messaging\Models\InAppNotification;
use App\Platform\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** The signed-in person's own in-app messages in this school: the bell. */
class NotificationController
{
    public function __construct(private readonly Tenancy $tenancy) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $notifications = $this->mine()
            ->when($request->boolean('unread'), fn ($query) => $query->whereNull('read_at'))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->cursorPaginate(20);

        return NotificationResource::collection($notifications)->additional(['meta' => ['unread' => $this->unreadCount()]]);
    }

    public function unread(): JsonResponse
    {
        return response()->json(['data' => ['unread' => $this->unreadCount()]]);
    }

    public function read(string $notification): NotificationResource
    {
        $row = $this->mine()->where('ulid', $notification)->firstOrFail();

        if ($row->read_at === null) {
            $row->forceFill(['read_at' => CarbonImmutable::now('UTC')])->save();
        }

        return new NotificationResource($row);
    }

    public function readAll(): JsonResponse
    {
        $this->mine()->whereNull('read_at')->update(['read_at' => CarbonImmutable::now('UTC')]);

        return response()->json(['data' => ['unread' => 0]]);
    }

    private function unreadCount(): int
    {
        return $this->mine()->whereNull('read_at')->count();
    }

    /** @return Builder<InAppNotification> */
    private function mine(): Builder
    {
        return InAppNotification::query()->where('user_id', $this->tenancy->require()->userId);
    }
}
