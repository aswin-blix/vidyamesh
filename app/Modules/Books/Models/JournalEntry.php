<?php

namespace App\Modules\Books\Models;

use App\Modules\Books\Enums\VoucherType;
use App\Platform\Tenancy\Concerns\BelongsToOrganization;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A posted journal entry (decision 110). Written only by the Journal; the database balances it,
 * numbers it from its year and never lets it change. Its campus (`school_id`) is the cost centre:
 * a school sees its own entries, the organization all of them.
 *
 * @property int $id
 * @property string $ulid
 * @property ?int $school_id
 * @property int $legal_entity_id
 * @property int $fiscal_year_id
 * @property int $fiscal_period_id
 * @property int $entry_no
 * @property CarbonImmutable $entry_date
 * @property VoucherType $voucher_type
 * @property string $event_key
 * @property string $source_type
 * @property int $source_id
 * @property string $narration
 * @property ?int $reverses_entry_id
 * @property ?int $posted_by empty for the daily run (decision 116)
 * @property CarbonImmutable $posted_at
 * @property-read FiscalYear $fiscalYear
 * @property-read Collection<int, JournalLine> $lines
 */
class JournalEntry extends Model implements TenantOwnedModel
{
    use BelongsToOrganization;
    use HasPublicId;

    public const UPDATED_AT = null;

    protected $guarded = ['id', 'ulid', 'organization_id', 'entry_no', 'posted_txid'];

    protected $hidden = ['posted_txid'];

    protected function casts(): array
    {
        return ['entry_date' => 'immutable_date', 'voucher_type' => VoucherType::class, 'posted_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<FiscalYear, $this> */
    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class);
    }

    /** @return HasMany<JournalLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class)->orderBy('id');
    }

    /** As printed: the year and the number, 2026-27/00012. */
    public function number(): string
    {
        return $this->fiscalYear->name.'/'.str_pad((string) $this->entry_no, 5, '0', STR_PAD_LEFT);
    }
}
