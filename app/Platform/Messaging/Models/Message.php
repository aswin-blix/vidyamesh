<?php

namespace App\Platform\Messaging\Models;

use App\Platform\Messaging\Enums\Channel;
use App\Platform\Messaging\Enums\MessageStatus;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One attempt on one channel for one person. The table is partitioned by month.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property int $message_batch_id
 * @property string $template_key
 * @property ?int $template_version
 * @property string $recipient_type
 * @property int $recipient_id
 * @property string $recipient_name
 * @property ?int $user_id
 * @property ?string $about_type
 * @property ?int $about_id
 * @property Channel $channel
 * @property ?string $to_address
 * @property string $language
 * @property ?string $subject
 * @property ?string $body
 * @property MessageStatus $status
 * @property ?string $skip_reason
 * @property ?string $provider
 * @property ?string $provider_message_id
 * @property ?string $error_code
 * @property int $units
 * @property string $cost
 * @property ?int $fallback_of_id
 * @property ?CarbonImmutable $held_until
 * @property ?CarbonImmutable $sent_at
 * @property ?CarbonImmutable $delivered_at
 * @property CarbonImmutable $created_at
 * @property-read MessageBatch $batch
 */
class Message extends Model implements TenantOwnedModel
{
    use BelongsToSchool;
    use HasPublicId;

    protected $guarded = ['id', 'organization_id', 'school_id'];

    protected function casts(): array
    {
        return [
            'channel' => Channel::class,
            'status' => MessageStatus::class,
            'units' => 'integer',
            'held_until' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
            'delivered_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<MessageBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(MessageBatch::class, 'message_batch_id');
    }
}
