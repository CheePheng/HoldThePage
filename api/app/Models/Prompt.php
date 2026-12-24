<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $version
 * @property string $label
 * @property string $body
 */
class Prompt extends Model
{
    protected $guarded = [];
}
