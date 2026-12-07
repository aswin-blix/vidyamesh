<?php

namespace App\Modules\Books\Http\Controllers;

use App\Modules\Books\Actions\FiscalYears;
use App\Modules\Books\Actions\LockPeriods;
use App\Modules\Books\Actions\SetUpBooks;
use App\Modules\Books\Http\Requests\LockPeriodRequest;
use App\Modules\Books\Models\Account;
use App\Modules\Books\Models\FiscalPeriod;
use App\Modules\Books\Models\FiscalYear;
use App\Modules\SchoolSetup\Models\BankAccount;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Platform\Approvals\Models\ApprovalRequest;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;

/** The books of each legal entity (decision 110): whether set up, their years and months, and locking a month. */
class BooksController
{
    public function index(): JsonResponse
    {
        $entities = LegalEntity::query()->where('is_active', true)->orderBy('name')->get();
        $years = FiscalYear::query()->with('periods')->whereIn('legal_entity_id', $entities->modelKeys())->orderByDesc('starts_on')->get()->groupBy('legal_entity_id');
        $setUp = Account::query()->whereIn('legal_entity_id', $entities->modelKeys())->distinct()->pluck('legal_entity_id')->all();
        $waiting = ApprovalRequest::query()->where('subject_type', (new FiscalPeriod)->getMorphClass())->where('status', 'pending')->pluck('subject_id')->all();
        $missingBanks = $this->missingBankAccounts($entities);
        $today = CarbonImmutable::now('Asia/Kolkata')->startOfDay();

        return response()->json(['data' => $entities->map(fn (LegalEntity $e) => [
            'id' => $e->ulid,
            'name' => $e->name,
            'basis' => $e->accounting_basis?->value,
            'books_start_on' => $e->books_start_on?->toDateString(),
            'set_up' => in_array($e->id, $setUp, true),
            'bank_accounts_missing' => $missingBanks[$e->id] ?? 0,
            'years' => ($years[$e->id] ?? collect())->map(fn (FiscalYear $y) => [
                'id' => $y->ulid,
                'name' => $y->name,
                'starts_on' => $y->starts_on->toDateString(),
                'ends_on' => $y->ends_on->toDateString(),
                'status' => $y->status->value,
                'entries' => $y->next_entry_no - 1,
                'periods' => $y->periods->map(fn (FiscalPeriod $p) => [
                    'id' => $p->ulid,
                    'name' => $p->name,
                    'starts_on' => $p->starts_on->toDateString(),
                    'ends_on' => $p->ends_on->toDateString(),
                    'status' => $p->status->value,
                    'locked_at' => $p->locked_at?->toIso8601String(),
                    'waiting' => in_array($p->id, $waiting, true),
                    'ended' => $p->ends_on->lessThan($today),
                ])->values()->all(),
            ])->values()->all(),
        ])->all()]);
    }

    public function setUp(string $entity, SetUpBooks $books): JsonResponse
    {
        $books->run($this->entity($entity));

        return $this->index()->setStatusCode(201);
    }

    public function addYear(string $entity, FiscalYears $years): JsonResponse
    {
        $years->addNext($this->entity($entity));

        return $this->index()->setStatusCode(201);
    }

    public function lock(LockPeriodRequest $request, string $period, LockPeriods $periods): JsonResponse
    {
        $found = FiscalPeriod::query()->where('ulid', $period)->firstOrFail();
        $periods->ask($found, trim((string) $request->validated('reason')));

        return $this->index();
    }

    private function entity(string $ulid): LegalEntity
    {
        return LegalEntity::query()->where('ulid', $ulid)->where('is_active', true)->firstOrFail();
    }

    /**
     * How many active bank accounts of each set-up entity have no account in its chart yet.
     *
     * @param  Collection<int, LegalEntity>  $entities
     * @return array<int, int>
     */
    private function missingBankAccounts(Collection $entities): array
    {
        $known = Account::query()->whereNotNull('bank_account_id')->pluck('bank_account_id')->all();

        return BankAccount::query()->whereIn('legal_entity_id', $entities->modelKeys())->where('is_active', true)->whereNotIn('id', $known)
            ->get()->countBy('legal_entity_id')->all();
    }
}
