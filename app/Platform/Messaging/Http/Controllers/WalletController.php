<?php

namespace App\Platform\Messaging\Http\Controllers;

use App\Platform\Messaging\Models\CreditTransaction;
use App\Platform\Messaging\Models\CreditWallet;
use App\Platform\Messaging\Wallets;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** This school's message credit, and its organization's, with every top-up, charge and refund. */
class WalletController
{
    public function index(): JsonResponse
    {
        $wallets = CreditWallet::query()->orderBy('channel')->get()
            ->sortBy(fn (CreditWallet $wallet) => $wallet->school_id === null ? 1 : 0)
            ->values()
            ->map(fn (CreditWallet $wallet) => [
                'id' => $wallet->ulid,
                'channel' => $wallet->channel->value,
                'scope' => $wallet->school_id === null ? 'organization' : 'school',
                'balance' => $wallet->balance,
                'price' => (string) Wallets::price($wallet->channel, 1)->getAmount(),
            ]);

        return response()->json(['data' => $wallets]);
    }

    public function transactions(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'channel' => ['nullable', 'in:sms,whatsapp,voice'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $page = CreditTransaction::query()
            ->with('wallet:id,channel,school_id')
            ->when($filters['channel'] ?? null, fn ($query, $channel) => $query->whereHas('wallet', fn ($wallet) => $wallet->where('channel', $channel)))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(25);

        return response()->json([
            'data' => collect($page->items())->map(fn (CreditTransaction $entry) => [
                'id' => $entry->ulid,
                'channel' => $entry->wallet->channel->value,
                'scope' => $entry->wallet->school_id === null ? 'organization' : 'school',
                'kind' => $entry->kind,
                'units' => $entry->units,
                'amount' => $entry->amount,
                'balance_after' => $entry->balance_after,
                'note' => $entry->note,
                'created_at' => $entry->created_at->toIso8601String(),
            ]),
            'meta' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'per_page' => $page->perPage()],
        ]);
    }
}
