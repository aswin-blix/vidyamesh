<?php

namespace App\Platform\Sequences\Models;

use App\Platform\Sequences\Enums\ResetRule;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;

/**
 * One row of a number series. The row with an empty period_key is the series: its
 * format, and its counter when it never resets. Other rows are per-period counters.
 *
 * @property int $id
 * @property string $ulid
 * @property int $organization_id
 * @property int $school_id
 * @property string $key
 * @property ?int $legal_entity_id
 * @property string $period_key
 * @property ?string $prefix
 * @property ?string $suffix
 * @property ?int $padding
 * @property ?ResetRule $reset_rule
 * @property int $next_value
 */
class NumberSequence extends Model implements TenantOwnedModel
{
    use BelongsToSchool;
    use HasPublicId;

    public const SERIES = '';

    protected $fillable = ['key', 'legal_entity_id', 'period_key', 'prefix', 'suffix', 'padding', 'reset_rule', 'next_value'];

    protected function casts(): array
    {
        return [
            'padding' => 'integer',
            'next_value' => 'integer',
            'reset_rule' => ResetRule::class,
        ];
    }

    public function auditSubjectType(): string
    {
        return 'number_series';
    }

    public function isSeries(): bool
    {
        return $this->period_key === self::SERIES;
    }
}
