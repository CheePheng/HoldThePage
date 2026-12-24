<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One try at a picture of the shop's cat. `problem` says why it can't be used, and is empty when it can.
 *
 * @property int $id
 * @property int $page_id
 * @property int $number
 * @property string|null $file
 * @property string $made_by
 * @property string $wish
 * @property array<string, mixed>|null $seen
 * @property string|null $problem
 * @property int $took_ms
 */
class Photo extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['seen' => 'array'];
    }

    /** @return BelongsTo<Page, $this> */
    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }
}
