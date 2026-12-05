<?php

namespace App\Platform\Console\SignUps\Models;

use App\Platform\Console\SignUps\Enums\Board;
use App\Platform\Console\SignUps\Enums\SignUpStatus;
use App\Platform\Plans\Models\Plan;
use App\Platform\Tenancy\Enums\OrganizationType;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A school asking to join (decision 74). Belongs to no tenant; only the console reaches it,
 * through the platform connection.
 *
 * @property int $id
 * @property string $ulid
 * @property SignUpStatus $status
 * @property string $key_hash
 * @property string $organization_name
 * @property OrganizationType $organization_type
 * @property string $school_name
 * @property Board $board
 * @property ?string $affiliation_no
 * @property ?string $udise_code
 * @property string $address
 * @property string $city
 * @property string $state
 * @property string $pin_code
 * @property string $slug
 * @property string $contact_name
 * @property string $contact_designation
 * @property string $contact_mobile
 * @property string $contact_email
 * @property string $locale
 * @property ?int $plan_id
 * @property ?Plan $plan
 * @property ?CarbonImmutable $email_verified_at
 * @property ?CarbonImmutable $mobile_verified_at
 * @property ?CarbonImmutable $submitted_at
 * @property ?CarbonImmutable $decided_at
 * @property ?int $decided_by
 * @property ?string $review_note
 * @property ?int $organization_id
 * @property ?string $ip
 * @property ?CarbonImmutable $created_at
 * @property ?CarbonImmutable $updated_at
 */
class SignUp extends Model
{
    use HasPublicId;

    protected $connection = 'platform';

    protected $table = 'signups';

    protected $guarded = ['id', 'ulid'];

    protected $hidden = ['key_hash'];

    protected function casts(): array
    {
        return [
            'status' => SignUpStatus::class,
            'organization_type' => OrganizationType::class,
            'board' => Board::class,
            'email_verified_at' => 'immutable_datetime',
            'mobile_verified_at' => 'immutable_datetime',
            'submitted_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Plan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /** @return HasMany<SignUpDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(SignUpDocument::class, 'signup_id');
    }

    /**
     * The documents that count: the newest of each kind.
     *
     * @return HasMany<SignUpDocument, $this>
     */
    public function currentDocuments(): HasMany
    {
        return $this->documents()->whereNull('replaced_at')->whereNotNull('uploaded_at');
    }
}
