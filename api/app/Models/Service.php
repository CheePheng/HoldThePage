<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string $unit
 * @property-read Pivot|null $pivot
 */
class Service extends Model
{
    public $timestamps = false;

    protected $guarded = [];
}
