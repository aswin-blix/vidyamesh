<?php

namespace App\Platform\Console\Http\Controllers;

use App\Platform\Console\Http\Requests\UpdateImplementationItemRequest;
use App\Platform\Console\Implementation\GoLiveChecks;
use App\Platform\Console\Implementation\ImplementationTracker;
use App\Platform\Console\Implementation\Models\ImplementationItem;
use App\Platform\Identity\Models\User;
use App\Platform\Identity\Store\UserDirectory;
use App\Platform\Tenancy\Enums\SchoolStatus;
use App\Platform\Tenancy\Models\School;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Console → Implementation: each school's go-live checklist (decision 75). */
class ImplementationController
{
    public function __construct(
        private readonly ImplementationTracker $tracker,
        private readonly UserDirectory $users,
        private readonly GoLiveChecks $checks,
    ) {}

    /** Schools and how far each has got. Opens on the schools not yet live. */
    public function index(Request $request): JsonResponse
    {
        $stage = $request->query('stage') === 'all' ? 'all' : 'setup';
        $search = trim((string) $request->query('search', ''));

        $page = School::on('platform')->with('organization')
            ->when($stage === 'setup', fn ($q) => $q->where('status', SchoolStatus::Setup->value),
                fn ($q) => $q->where('status', '<>', SchoolStatus::Closed->value))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.addcslashes(mb_strtolower($search), '%_\\').'%';
                $q->where(fn ($w) => $w->whereLike('name', $like)->orWhereLike('slug', $like)
                    ->orWhereHas('organization', fn ($o) => $o->whereLike('name', $like)));
            })
            ->orderBy('created_at')->orderBy('id')
            ->paginate(min(100, max(10, (int) $request->query('per_page', 25))));

        /** @var list<School> $schools */
        $schools = $page->items();
        $progress = $this->tracker->progress(array_map(fn (School $s) => $s->id, $schools));

        return response()->json([
            'data' => array_map(fn (School $s) => [...$this->school($s), 'progress' => $progress[$s->id]], $schools),
            'meta' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage()],
        ]);
    }

    public function show(Request $request, string $school): JsonResponse
    {
        $row = $this->find($school);
        // Schools made before the tracker, and items added to the checklist since, get their rows now.
        $this->tracker->start($row);

        return response()->json([
            'data' => [
                ...$this->school($row),
                'progress' => $this->tracker->progress([$row->id])[$row->id],
                'items' => $this->items($row),
                // The automatic go-live checks the modules declared (decision 79).
                'checks' => $this->checks->results($row),
                'staff' => $request->user()?->can('platform.implementation.manage')
                    ? $this->users->platformStaff()->map(fn (User $u) => ['id' => $u->ulid, 'name' => $u->name])->values()->all()
                    : [],
            ],
        ]);
    }

    public function update(UpdateImplementationItemRequest $request, string $school, string $key): JsonResponse
    {
        $row = $this->find($school);
        /** @var array{status: string, owner?: ?string, due_on?: ?string, done_on?: ?string, notes?: ?string} $data */
        $data = $request->validated();
        $item = $this->tracker->update($row, $key, $data);

        return response()->json(['data' => $this->item($item, $this->staffNames([$item->owner_user_id]))]);
    }

    private function find(string $ulid): School
    {
        return School::on('platform')->with('organization')->where('ulid', $ulid)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function school(School $school): array
    {
        $organization = $school->organization ?? abort(404);

        return [
            'id' => $school->ulid,
            'name' => $school->name,
            'slug' => $school->slug,
            'status' => $school->status->value,
            'go_live_on' => $school->go_live_on?->toDateString(),
            'organization' => ['id' => $organization->ulid, 'name' => $organization->name],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function items(School $school): array
    {
        $items = $this->tracker->items($school);
        $names = $this->staffNames($items->pluck('owner_user_id')->all());

        return $items->map(fn (ImplementationItem $item) => $this->item($item, $names))->values()->all();
    }

    /**
     * @param  array<int, ?int>  $ids
     * @return array<int, array{id: string, name: string}>
     */
    private function staffNames(array $ids): array
    {
        $names = [];
        foreach (array_unique(array_filter($ids)) as $id) {
            $user = $this->users->find($id);
            if ($user !== null) {
                $names[$id] = ['id' => $user->ulid, 'name' => $user->name];
            }
        }

        return $names;
    }

    /**
     * @param  array<int, array{id: string, name: string}>  $names
     * @return array<string, mixed>
     */
    private function item(ImplementationItem $item, array $names): array
    {
        $definition = ImplementationTracker::checklist()[$item->key];

        return [
            'key' => $item->key,
            'code' => $definition['code'],
            'section' => $definition['code'][0],
            'owner_side' => $definition['owner'],
            'blocks' => $definition['blocks'],
            'status' => $item->status->value,
            'owner' => $item->owner_user_id === null ? null : ($names[$item->owner_user_id] ?? null),
            'due_on' => $item->due_on?->toDateString(),
            'done_on' => $item->done_on?->toDateString(),
            'notes' => $item->notes,
            'updated_at' => $item->updated_at->toIso8601String(),
        ];
    }
}
