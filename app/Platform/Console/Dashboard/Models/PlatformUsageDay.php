<?php

namespace App\Platform\Console\Dashboard\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Messages across the platform on one day in India, on one channel (decision 77). Written nightly
 * by `UsageSummary`; read only by the console, on the platform connection.
 *
 * @property int $id
 * @property CarbonImmutable $day
 * @property string $channel
 * @property int $sent
 * @property int $failed
 * @property int $skipped
 * @property int $units
 * @property string $cost decimal string, rupees
 * @property CarbonImmutable $summarised_at
 */
class PlatformUsageDay extends Model
{
    protected $connection = 'platform';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'day' => 'immutable_date',
            'sent' => 'integer',
            'failed' => 'integer',
            'skipped' => 'integer',
            'units' => 'integer',
            'summarised_at' => 'immutable_datetime',
        ];
    }
}
