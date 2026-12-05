<?php

namespace App\Platform\Messaging;

use App\Platform\Identity\Enums\MembershipStatus;
use App\Platform\Identity\Models\Membership;
use App\Platform\Messaging\Contracts\MessageRecipient;
use App\Platform\Messaging\Recipients\MemberRecipient;
use App\Platform\Tenancy\Tenancy;

/**
 * Where modules send messages from:
 *
 *   app(Messaging::class)->to($recipients)->about($record)->template('approvals.waiting', ['title' => …])->send();
 *
 * People, not numbers: each recipient's language, opt-outs and quiet hours are applied.
 */
final class Messaging
{
    /** @param iterable<MessageRecipient>|MessageRecipient $recipients */
    public function to(iterable|MessageRecipient $recipients): PendingMessage
    {
        $list = $recipients instanceof MessageRecipient ? [$recipients] : $recipients;
        $targets = [];

        foreach ($list as $recipient) {
            $targets[$recipient->recipientType().':'.$recipient->recipientId()] = [$recipient->recipientType(), $recipient->recipientId()];
        }

        return new PendingMessage(array_values($targets));
    }

    /** @param iterable<int> $membershipIds staff or organization members */
    public function toMembers(iterable $membershipIds): PendingMessage
    {
        $targets = [];
        foreach ($membershipIds as $id) {
            $targets[$id] = [MemberRecipient::TYPE, (int) $id];
        }

        return new PendingMessage(array_values($targets));
    }

    /**
     * People by account, reached through their active membership here: this school's if they
     * have one, otherwise the organization's. Someone with neither is left out.
     *
     * @param  list<int>  $userIds
     */
    public function toUsers(array $userIds): PendingMessage
    {
        $byUser = [];

        if ($userIds !== []) {
            $schoolId = app(Tenancy::class)->require()->schoolId;

            Membership::query()
                ->where(fn ($query) => $query->where('school_id', $schoolId)->orWhereNull('school_id'))
                ->whereIn('user_id', array_values(array_unique($userIds)))
                ->where('status', MembershipStatus::Active->value)
                ->get(['id', 'user_id', 'school_id'])
                ->sortBy(fn (Membership $membership) => $membership->school_id === null ? 1 : 0)
                ->each(function (Membership $membership) use (&$byUser): void {
                    $byUser[$membership->user_id] ??= $membership->id;
                });
        }

        return $this->toMembers(array_values($byUser));
    }
}
