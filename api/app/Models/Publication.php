<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $page_id
 * @property int $revision
 * @property string $url
 * @property Carbon $published_at
 */
class Publication extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }
}
