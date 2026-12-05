<?php

namespace App\Platform\Messaging\Models;

use App\Platform\Messaging\Enums\MessageCategory;
use App\Platform\Messaging\Enums\Priority;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;

/**
 * One send: a template to a group of people.
 *
 * @property int $id
 * @property string $ulid
 * @property int $organization_id
 * @property int $school_id
 * @property string $template_key
 * @property MessageCategory $category
 * @property Priority $priority
 * @property list<string> $channel_order
 * @property array<string, string> $variables
 * @property ?string $about_type
 * @property ?int $about_id
 * @property int $total
 * @property string $cost
 * @property ?int $requested_by
 */
class MessageBatch extends Model implements TenantOwnedModel
{
    use BelongsToSchool;
    use HasPublicId;

    protected $fillable = ['template_key', 'category', 'priority', 'channel_order', 'variables', 'about_type', 'about_id', 'total', 'cost', 'requested_by'];

    protected function casts(): array
    {
        return [
            'category' => MessageCategory::class,
            'priority' => Priority::class,
            'channel_order' => 'array',
            'variables' => 'array',
            'total' => 'integer',
        ];
    }
}
