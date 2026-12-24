<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $kg
 * @property int $how_many
 * @property int|null $price_sen
 */
class Washer extends Model
{
    public $timestamps = false;

    protected $guarded = [];
}
