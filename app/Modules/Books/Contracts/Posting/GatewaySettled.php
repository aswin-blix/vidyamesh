<?php

namespace App\Modules\Books\Contracts\Posting;

use App\Modules\SchoolSetup\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A payment gateway settles to the entity's bank: the gross it collected, less its fee and the
 * GST on the fee, which the school bears (document 10, Section 12, point 5: treated as a cost).
 */
final readonly class GatewaySettled extends PostingEvent
{
    public function __construct(LegalEntity $entity, CarbonImmutable $date, Model $source, string $narration, public int $gatewayAccountId, public int $bankAccountId, public string $gross, public string $fee, public string $gst, ?string $occasion = null)
    {
        parent::__construct($entity, $date, $source, $narration, null, $occasion);
    }

    protected function kind(): string
    {
        return 'books.gateway_settled';
    }
}
