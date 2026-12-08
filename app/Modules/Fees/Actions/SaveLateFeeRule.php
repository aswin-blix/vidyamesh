<?php

namespace App\Modules\Fees\Actions;

use App\Modules\Fees\Enums\FeeHeadKind;
use App\Modules\Fees\Enums\LateFeeMode;
use App\Modules\Fees\Models\FeeHead;
use App\Modules\Fees\Models\LateFeeRule;
use App\Modules\SchoolSetup\Models\AcademicYear;
use Brick\Math\BigDecimal;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds, changes, archives and brings back late fee rules (decision 114). A fee head has at most one
 * rule a year among those not archived. No late fee is charged until a school adds a rule.
 */
final class SaveLateFeeRule
{
    /**
     * @param  array{academic_year?: string, name: string, heads?: list<string>, mode: string, amount?: ?string,
     *     slabs?: ?list<array{days: int|string, amount: string}>, grace_days?: ?int, cap_amount?: ?string, fine_head: string}  $input
     */
    public function save(?LateFeeRule $rule, array $input): LateFeeRule
    {
        $year = $rule !== null ? $rule->academicYear : AcademicYear::query()->where('ulid', (string) ($input['academic_year'] ?? ''))->first()
            ?? throw ValidationException::withMessages(['academic_year' => __('fees.year_unknown')]);
        if ($year->isClosed()) {
            throw ValidationException::withMessages(['academic_year' => __('fees.year_closed', ['year' => $year->name])]);
        }

        $ulids = array_values(array_unique($input['heads'] ?? []));
        $heads = FeeHead::query()->active()->whereIn('ulid', $ulids)->whereIn('kind', [FeeHeadKind::Recurring->value, FeeHeadKind::OneTime->value])->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
        if (count($heads) !== count($ulids)) {
            throw ValidationException::withMessages(['heads' => __('fees.late_fee_heads_unknown')]);
        }
        $fine = FeeHead::query()->active()->where('ulid', $input['fine_head'])->where('kind', FeeHeadKind::Fine->value)->first()
            ?? throw ValidationException::withMessages(['fine_head' => __('fees.late_fee_fine_unknown')]);

        $mode = LateFeeMode::from($input['mode']);
        $amount = null;
        $slabs = null;
        if ($mode === LateFeeMode::Slab) {
            $slabs = collect($input['slabs'] ?? [])->map(fn (array $s) => ['days' => (int) $s['days'], 'amount' => (string) BigDecimal::of($s['amount'])->toScale(2)])->values();
            if ($slabs->isEmpty() || $slabs->pluck('days')->unique()->count() !== $slabs->count() || $slabs->contains(fn (array $s) => BigDecimal::of($s['amount'])->isLessThanOrEqualTo(0))) {
                throw ValidationException::withMessages(['slabs' => __('fees.late_fee_slabs_invalid')]);
            }
            $slabs = $slabs->sortBy('days')->values()->all();
        } else {
            if (($input['amount'] ?? null) === null || BigDecimal::of((string) $input['amount'])->isLessThanOrEqualTo(0)) {
                throw ValidationException::withMessages(['amount' => __('fees.amount_invalid')]);
            }
            $amount = (string) BigDecimal::of((string) $input['amount'])->toScale(2);
        }
        $cap = ($input['cap_amount'] ?? null) === null || $input['cap_amount'] === '' ? null : (string) BigDecimal::of((string) $input['cap_amount'])->toScale(2);

        $rule ??= new LateFeeRule(['academic_year_id' => $year->id]);
        $rule->fill([
            'name' => trim($input['name']), 'heads' => $heads, 'mode' => $mode, 'amount' => $amount, 'slabs' => $slabs,
            'grace_days' => (int) ($input['grace_days'] ?? 0), 'cap_amount' => $cap, 'fee_head_id' => $fine->id,
        ]);

        return $this->guard($rule);
    }

    public function archive(LateFeeRule $rule): LateFeeRule
    {
        $rule->forceFill(['archived_at' => now()])->save();

        return $rule;
    }

    public function restore(LateFeeRule $rule): LateFeeRule
    {
        $rule->forceFill(['archived_at' => null]);

        return $this->guard($rule);
    }

    private function guard(LateFeeRule $rule): LateFeeRule
    {
        try {
            DB::transaction(function () use ($rule) {
                // One rule a year for each fee head: an empty list is every head.
                $other = LateFeeRule::query()->active()->where('academic_year_id', $rule->academic_year_id)
                    ->when($rule->exists, fn ($q) => $q->whereKeyNot($rule->id))->lockForUpdate()->get()
                    ->first(fn (LateFeeRule $o) => $o->heads === [] || $rule->heads === [] || array_intersect($o->heads, $rule->heads) !== []);
                if ($other !== null) {
                    throw ValidationException::withMessages(['heads' => __('fees.late_fee_overlaps', ['name' => $other->name])]);
                }
                $rule->save();
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => __('fees.late_fee_name_taken', ['name' => $rule->name])]);
        }

        return $rule;
    }
}
