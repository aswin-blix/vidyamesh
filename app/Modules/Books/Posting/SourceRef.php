<?php

namespace App\Modules\Books\Posting;

use Illuminate\Database\Eloquent\Model;

/** A source record named by its morph type and key, for a reversal of an entry posted from it. */
final class SourceRef extends Model
{
    public function __construct(private readonly string $type = '', int $id = 0)
    {
        parent::__construct();
        $this->setAttribute($this->getKeyName(), $id);
    }

    public function getMorphClass(): string
    {
        return $this->type;
    }
}
