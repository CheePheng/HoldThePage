<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One line in a page's history. Only ever added, never changed.
 *
 * @property int $id
 * @property int $page_id
 * @property string $what
 * @property string|null $who
 * @property int $ticket
 * @property array<string, mixed>|null $detail
 * @property Carbon $created_at
 */
class PageEvent extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected function casts(): array
    {
        return ['detail' => 'array'];
    }
}
