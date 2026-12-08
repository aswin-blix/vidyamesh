<?php

namespace App\Modules\Fees\Contracts;

use App\Modules\Students\Models\Student;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A charge another module puts on a student (decision 117; document 11): a library fine, a bus
 * fee, a uniform sold. `feeHead` is the public ID of a charge or fine head the module was set up
 * with; `source` is the module's own record, which the due names, once. It is owed from `on`
 * (today when not given), in the books from that day, and due on `dueOn`.
 */
final readonly class Charge
{
    public function __construct(
        public Student $student,
        public string $feeHead,
        public string $amount,
        public string $label,
        public CarbonImmutable $dueOn,
        public Model $source,
        public ?CarbonImmutable $on = null,
    ) {}
}
