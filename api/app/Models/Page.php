<?php

namespace App\Models;

use App\Enums\PageStatus;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $shop_id
 * @property int $prompt_id
 * @property PageStatus $status
 * @property Carbon $status_at
 * @property int $ticket
 * @property string|null $worker
 * @property int $deaths
 * @property int $drafts_written
 * @property int|null $photos_count
 * @property-read Photo|null $photo
 * @property int|null $score
 * @property string|null $held_because
 * @property int $revision
 * @property int $sent_revision
 * @property string|null $sent_hash
 * @property Carbon|null $live_at
 * @property Carbon|null $job_sent_at
 * @property Carbon $updated_at
 * @property-read Shop $shop
 * @property-read Prompt $prompt
 * @property-read Draft|null $latestDraft
 * @property-read Collection<int, Draft> $drafts
 * @property-read Collection<int, Publication> $publications
 * @property-read Collection<int, PageEvent> $events
 */
class Page extends Model
{
    protected $guarded = [];

    /** Milliseconds matter here: several workers change pages within the same second. */
    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected function casts(): array
    {
        return [
            'status' => PageStatus::class,
            'status_at' => 'datetime',
            'live_at' => 'datetime',
            'job_sent_at' => 'datetime',
        ];
    }

    public function moveTo(PageStatus $status): self
    {
        return $this->fill(['status' => $status, 'status_at' => now(), 'job_sent_at' => null]);
    }

    /**
     * When the page's next step failed for the first time, or when the page got a new job for it. That counts, too, or a page
     * that nobody ever tries would wait for ever. Null when neither has happened.
     */
    public function stuckSince(): ?Carbon
    {
        $lastStep = (int) $this->events()->whereNotIn('what', ['taken', 'taken-over', 'refused', 'put-back', 'rescued'])->max('id');

        return $this->events()->whereIn('what', ['put-back', 'rescued'])->firstWhere('id', '>', $lastStep)?->created_at;
    }

    /** @param array<string, mixed> $detail */
    public function note(string $what, ?string $who, array $detail = []): void
    {
        $this->events()->create(['what' => $what, 'who' => $who, 'ticket' => $this->ticket, 'detail' => array_filter($detail, fn ($value) => $value !== null)]);
    }

    /** @return BelongsTo<Shop, $this> */
    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    /** @return BelongsTo<Prompt, $this> */
    public function prompt(): BelongsTo
    {
        return $this->belongsTo(Prompt::class);
    }

    /** @return HasMany<Draft, $this> */
    public function drafts(): HasMany
    {
        return $this->hasMany(Draft::class)->orderBy('number');
    }

    /** @return HasOne<Draft, $this> */
    public function latestDraft(): HasOne
    {
        return $this->hasOne(Draft::class)->ofMany('number', 'max');
    }

    /** @return HasMany<Photo, $this> */
    public function photos(): HasMany
    {
        return $this->hasMany(Photo::class)->orderBy('number');
    }

    /** @return HasOne<Photo, $this> the picture that is good enough, if there is one */
    public function photo(): HasOne
    {
        return $this->hasOne(Photo::class)->whereNull('problem');
    }

    /** @return HasMany<Publication, $this> */
    public function publications(): HasMany
    {
        return $this->hasMany(Publication::class)->orderBy('revision');
    }

    /** @return HasMany<PageEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(PageEvent::class)->orderBy('id');
    }
}
