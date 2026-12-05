<?php

namespace App\Platform\Messaging\Models;

use App\Platform\Audit\Concerns\Auditable;
use App\Platform\Messaging\Enums\Channel;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;

/**
 * A school's own wording for one template, channel and language, with what the provider
 * needs (DLT template ID, WhatsApp template name) and whether the provider approved it.
 *
 * @property int $id
 * @property string $ulid
 * @property string $template_key
 * @property Channel $channel
 * @property string $language
 * @property ?string $subject
 * @property string $body
 * @property ?string $dlt_template_id
 * @property ?string $whatsapp_template_name
 * @property string $provider_status
 * @property int $version
 */
class MessageTemplate extends Model implements TenantOwnedModel
{
    use Auditable;
    use BelongsToSchool;
    use HasPublicId;

    protected $fillable = ['template_key', 'channel', 'language', 'subject', 'body', 'dlt_template_id', 'whatsapp_template_name', 'provider_status', 'version'];

    protected function casts(): array
    {
        return ['channel' => Channel::class, 'version' => 'integer'];
    }

    public function isApproved(): bool
    {
        return $this->provider_status === 'approved';
    }

    public function auditSubjectType(): string
    {
        return 'message_template';
    }

    public function auditLabel(): ?string
    {
        return "{$this->template_key} ({$this->channel->value}, {$this->language})";
    }

    /** @return list<string> */
    protected function auditedFields(): array
    {
        return ['subject', 'body', 'dlt_template_id', 'whatsapp_template_name', 'provider_status', 'version'];
    }
}
