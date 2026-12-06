<?php

namespace App\Platform\Console\Implementation;

use App\Platform\Audit\AuditLogger;
use App\Platform\Console\Implementation\Enums\ItemStatus;
use App\Platform\Console\Implementation\Models\ImplementationItem;
use App\Platform\Console\Subscriptions\OrganizationPlan;
use App\Platform\Identity\Store\UserDirectory;
use App\Platform\Tenancy\Models\School;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Each school's go-live checklist (decision 75), from document 16. Read and written by the
 * Super Admin console, through the platform connection; a school moves its own setup items
 * forward only through markFromSetup() (decision 82).
 */
final class ImplementationTracker
{
    /** Items a sign-up covers: the form, its documents, and the approval itself. */
    public const FROM_SIGN_UP = ['signup_form', 'verification_documents', 'approval'];

    /** Items a school marks itself from the setup wizard (decision 82). */
    public const FROM_SETUP = ['profile_branding', 'entities_banks', 'academic_year'];

    /** @var array<string, array{code: string, owner: ?string, blocks: ?string}>|null */
    private static ?array $checklist = null;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly UserDirectory $users,
    ) {}

    /** @return array<string, array{code: string, owner: ?string, blocks: ?string}> in document order */
    public static function checklist(): array
    {
        /** @var array<string, array{code: string, owner: ?string, blocks: ?string}> */
        return self::$checklist ??= require __DIR__.'/checklist.php';
    }

    /** Adds the rows a school is missing: all of them for a new school, new items for older ones. */
    public function start(School $school): void
    {
        $existing = ImplementationItem::on('platform')->where('school_id', $school->id)->pluck('key')->all();
        $missing = array_diff(array_keys(self::checklist()), $existing);

        if ($missing === []) {
            return;
        }

        $now = CarbonImmutable::now('UTC');
        // Two staff opening a new tracker at once must not fail: the second insert adds nothing.
        ImplementationItem::on('platform')->insertOrIgnore(array_map(fn (string $key) => [
            'ulid' => (string) Str::ulid(),
            'organization_id' => $school->organization_id,
            'school_id' => $school->id,
            'key' => $key,
            'status' => ItemStatus::NotStarted->value,
            'created_at' => $now,
            'updated_at' => $now,
        ], array_values($missing)));
    }

    /** After a sign-up is approved: what it covered is done, on the day of approval. */
    public function markSignUpDone(School $school): void
    {
        $this->start($school);

        ImplementationItem::on('platform')->where('school_id', $school->id)->whereIn('key', self::FROM_SIGN_UP)
            ->update(['status' => ItemStatus::Done->value, 'done_on' => OrganizationPlan::today()->toDateString(), 'updated_at' => CarbonImmutable::now('UTC')]);
    }

    /**
     * The setup wizard moves one of the school's own setup items forward (decision 82): to done,
     * or to in progress when part of it is not built yet. Never back, and never its owner, due
     * date or notes. Returns the item as it stands afterwards.
     */
    public function markFromSetup(School $school, string $key, ItemStatus $status): ImplementationItem
    {
        if (! in_array($key, self::FROM_SETUP, true) || ! in_array($status, [ItemStatus::InProgress, ItemStatus::Done], true)) {
            throw new \InvalidArgumentException("The setup wizard cannot mark [{$key}] as [{$status->value}].");
        }

        $this->start($school);
        $item = ImplementationItem::on('platform')->where('school_id', $school->id)->where('key', $key)->firstOrFail();
        $forward = $status === ItemStatus::Done ? ! $item->status->isClosed() : $item->status === ItemStatus::NotStarted;
        if (! $forward) {
            return $item;
        }

        $old = $this->values($item);
        $item->forceFill(['status' => $status, 'done_on' => $status === ItemStatus::Done ? OrganizationPlan::today() : null])->save();
        $new = $this->values($item);
        $changed = array_keys(array_diff_assoc(array_map('strval', $new), array_map('strval', $old)));
        $this->audit->record('implementation.updated', $item,
            array_intersect_key($old, array_flip($changed)) + ['item' => $key],
            array_intersect_key($new, array_flip($changed)) + ['item' => $key],
            label: $school->name.' · '.self::checklist()[$key]['code']);

        return $item;
    }

    /**
     * The school's items in document order. Items no longer in the checklist are left out.
     *
     * @return Collection<int, ImplementationItem>
     */
    public function items(School $school): Collection
    {
        $order = array_flip(array_keys(self::checklist()));

        return ImplementationItem::on('platform')->where('school_id', $school->id)->whereIn('key', array_keys($order))->get()
            ->sortBy(fn (ImplementationItem $item) => $order[$item->key])->values();
    }

    /**
     * Changes one item. Done gets today's date unless another is given; any other status has none.
     *
     * @param  array{status: string, owner?: ?string, due_on?: ?string, done_on?: ?string, notes?: ?string}  $data  owner is a staff member's public ID
     */
    public function update(School $school, string $key, array $data): ImplementationItem
    {
        if (! array_key_exists($key, self::checklist())) {
            abort(404);
        }

        $this->start($school);
        $item = ImplementationItem::on('platform')->where('school_id', $school->id)->where('key', $key)->firstOrFail();
        $old = $this->values($item);

        $status = ItemStatus::from($data['status']);
        $ownerId = null;
        if (($data['owner'] ?? null) !== null) {
            $ownerId = $this->users->platformStaff()->firstWhere('ulid', $data['owner'])->id
                ?? throw ValidationException::withMessages(['owner' => __('console.implementation.not_staff')]);
        }

        $doneOn = null;
        if ($status === ItemStatus::Done) {
            $doneOn = ($data['done_on'] ?? null) !== null
                ? CarbonImmutable::parse((string) $data['done_on'])
                : ($item->done_on ?? OrganizationPlan::today());

            if ($doneOn->greaterThan(OrganizationPlan::today())) {
                throw ValidationException::withMessages(['done_on' => __('console.implementation.done_future')]);
            }
        }

        $notes = trim((string) ($data['notes'] ?? ''));
        $item->forceFill([
            'status' => $status,
            'owner_user_id' => $ownerId,
            'due_on' => $data['due_on'] ?? null,
            'done_on' => $doneOn,
            'notes' => $notes === '' ? null : $notes,
        ]);

        if (! $item->isDirty()) {
            return $item;
        }

        $item->save();
        $new = $this->values($item);
        $changed = array_keys(array_diff_assoc(array_map('strval', $new), array_map('strval', $old)));

        if ($changed !== []) {
            $this->audit->record('implementation.updated', $item,
                array_intersect_key($old, array_flip($changed)) + ['item' => $key],
                array_intersect_key($new, array_flip($changed)) + ['item' => $key],
                label: $school->name.' · '.self::checklist()[$key]['code']);
        }

        return $item;
    }

    /**
     * Progress for the list: items finished, items that block go-live still open, overdue ones,
     * and the next due date, per school.
     *
     * @param  list<int>  $schoolIds
     * @return array<int, array{total: int, closed: int, blocking_open: int, overdue: int, next_due_on: ?string}>
     */
    public function progress(array $schoolIds): array
    {
        $checklist = self::checklist();
        $blocking = array_keys(array_filter($checklist, fn (array $item) => $item['blocks'] === 'yes'));
        $today = OrganizationPlan::today();
        /** @var array<int, int> $closed */
        $closed = [];
        /** @var array<int, int> $blockingClosed */
        $blockingClosed = [];
        /** @var array<int, int> $overdue */
        $overdue = [];
        /** @var array<int, string> $nextDue earliest open due date per school */
        $nextDue = [];

        $rows = ImplementationItem::on('platform')->whereIn('school_id', $schoolIds)->whereIn('key', array_keys($checklist))
            ->get(['school_id', 'key', 'status', 'due_on']);

        foreach ($rows as $item) {
            $id = $item->school_id;
            if ($item->status->isClosed()) {
                $closed[$id] = ($closed[$id] ?? 0) + 1;
                if (in_array($item->key, $blocking, true)) {
                    $blockingClosed[$id] = ($blockingClosed[$id] ?? 0) + 1;
                }
            } elseif ($item->due_on !== null) {
                if ($item->due_on->lessThan($today)) {
                    $overdue[$id] = ($overdue[$id] ?? 0) + 1;
                }
                $due = $item->due_on->toDateString();
                if (! isset($nextDue[$id]) || $due < $nextDue[$id]) {
                    $nextDue[$id] = $due;
                }
            }
        }

        $result = [];
        foreach ($schoolIds as $id) {
            $result[$id] = [
                'total' => count($checklist),
                'closed' => $closed[$id] ?? 0,
                'blocking_open' => count($blocking) - ($blockingClosed[$id] ?? 0),
                'overdue' => $overdue[$id] ?? 0,
                'next_due_on' => $nextDue[$id] ?? null,
            ];
        }

        return $result;
    }

    /** @return array<string, mixed> */
    private function values(ImplementationItem $item): array
    {
        return [
            'status' => $item->status->value,
            'owner' => $item->owner_user_id === null ? null : $this->users->find($item->owner_user_id)?->name,
            'due_on' => $item->due_on?->toDateString(),
            'done_on' => $item->done_on?->toDateString(),
            'notes' => $item->notes,
        ];
    }
}
