<?php

namespace App\Platform\Console\SignUps\Models;

use App\Platform\Console\SignUps\Enums\DocumentKind;
use App\Platform\Files\Enums\ScanStatus;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A verification document of a sign-up. The bytes are in the bucket, reached only through
 * FileStorage; this row is everything else.
 *
 * @property int $id
 * @property string $ulid
 * @property int $signup_id
 * @property SignUp $signUp
 * @property DocumentKind $kind
 * @property string $path
 * @property string $original_name
 * @property ?string $mime
 * @property ?int $size_bytes
 * @property ?string $checksum
 * @property ScanStatus $scan_status
 * @property ?CarbonImmutable $uploaded_at
 * @property ?CarbonImmutable $scanned_at
 * @property ?CarbonImmutable $replaced_at
 */
class SignUpDocument extends Model
{
    use HasPublicId;

    protected $connection = 'platform';

    protected $table = 'signup_documents';

    protected $guarded = ['id', 'ulid'];

    protected function casts(): array
    {
        return [
            'kind' => DocumentKind::class,
            'scan_status' => ScanStatus::class,
            'size_bytes' => 'integer',
            'uploaded_at' => 'immutable_datetime',
            'scanned_at' => 'immutable_datetime',
            'replaced_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<SignUp, $this> */
    public function signUp(): BelongsTo
    {
        return $this->belongsTo(SignUp::class, 'signup_id');
    }
}
