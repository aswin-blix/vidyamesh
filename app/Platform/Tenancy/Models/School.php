<?php

namespace App\Platform\Tenancy\Models;

use App\Platform\Tenancy\Concerns\TenantOwned;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Platform\Tenancy\Enums\Board;
use App\Platform\Tenancy\Enums\SchoolStatus;
use App\Platform\Tenancy\Exceptions\TenantBoundaryViolation;
use App\Support\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A campus inside an organization. Most data belongs to one school.
 *
 * @property int $id
 * @property string $ulid
 * @property int $organization_id
 * @property string $name
 * @property ?string $name_local
 * @property string $slug
 * @property ?string $institution_type
 * @property ?string $medium
 * @property ?string $affiliation_no
 * @property ?string $udise_code
 * @property ?Board $board
 * @property ?string $address
 * @property ?string $city
 * @property ?int $state_id
 * @property ?string $pin_code
 * @property ?string $phone
 * @property ?string $email
 * @property string $timezone
 * @property SchoolStatus $status
 * @property array<string, mixed> $branding
 * @property ?Carbon $go_live_on
 * @property-read ?State $state
 */
class School extends Model implements TenantOwnedModel
{
    use HasPublicId;
    use TenantOwned;

    protected $fillable = [
        'name', 'name_local', 'institution_type', 'medium', 'affiliation_no', 'udise_code', 'board',
        'address', 'city', 'state_id', 'pin_code', 'phone', 'email', 'branding',
    ];

    protected $attributes = [
        'branding' => '{}',
    ];

    protected function casts(): array
    {
        return [
            'status' => SchoolStatus::class,
            'board' => Board::class,
            'branding' => 'array',
            'go_live_on' => 'date',
        ];
    }

    /** @return BelongsTo<State, $this> */
    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    // A school is its own boundary inside its organization.
    public function tenantOrganizationColumn(): string
    {
        return 'organization_id';
    }

    public function tenantSchoolColumn(): ?string
    {
        return 'id';
    }

    protected function assignTenantOnCreate(): void
    {
        if (! $this->usesPlatformConnection()) {
            throw TenantBoundaryViolation::consoleOnly(static::class);
        }
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
