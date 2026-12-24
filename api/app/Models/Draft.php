<?php

namespace App\Models;

use App\Writing\PageCopy;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $page_id
 * @property int $number
 * @property int|null $prompt_id
 * @property string $written_by
 * @property array<string, mixed> $copy
 * @property int|null $score
 * @property int $tokens_in
 * @property int $tokens_out
 * @property int $took_ms
 * @property Carbon $created_at
 * @property-read Collection<int, Finding> $findings
 */
class Draft extends Model
{
    protected $guarded = [];

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected function casts(): array
    {
        return ['copy' => 'array'];
    }

    public function pageCopy(): PageCopy
    {
        return PageCopy::fromArray($this->copy);
    }

    /** @return BelongsTo<Page, $this> */
    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    /** @return HasMany<Finding, $this> */
    public function findings(): HasMany
    {
        return $this->hasMany(Finding::class)->orderBy('id');
    }
}
