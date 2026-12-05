<?php

namespace App\Platform\Tenancy\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A state or union territory of India (decision 78), with its GST state code. A platform master
 * list: everyone reads it, nobody but migrations writes it.
 *
 * @property int $id
 * @property string $gst_code
 * @property string $name
 */
class State extends Model
{
    public $timestamps = false;

    protected $guarded = ['*'];
}
