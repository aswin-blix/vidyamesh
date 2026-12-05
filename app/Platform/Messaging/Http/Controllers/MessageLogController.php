<?php

namespace App\Platform\Messaging\Http\Controllers;

use App\Platform\Messaging\Enums\Channel;
use App\Platform\Messaging\Enums\MessageStatus;
use App\Platform\Messaging\Http\Resources\MessageResource;
use App\Platform\Messaging\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/** Every message this school sent or skipped, newest first, with why. */
class MessageLogController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'channel' => ['nullable', Rule::enum(Channel::class)],
            'status' => ['nullable', Rule::enum(MessageStatus::class)],
            'template' => ['nullable', 'string', 'max:80'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'between:10,100'],
        ]);

        $messages = Message::query()
            ->when($filters['channel'] ?? null, fn ($query, $channel) => $query->where('channel', $channel))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['template'] ?? null, fn ($query, $template) => $query->where('template_key', $template))
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->whereLike('recipient_name', '%'.addcslashes((string) $search, '%_\\').'%'))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 25));

        return MessageResource::collection($messages);
    }
}
