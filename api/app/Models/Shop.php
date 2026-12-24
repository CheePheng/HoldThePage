<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string $town
 * @property string $street
 * @property string $nearby
 * @property string $phone
 * @property int $opens_at
 * @property int $closes_at
 * @property int $wash_minutes
 * @property int $dryers
 * @property int $dryer_minutes
 * @property int $parking_bays
 * @property bool $wifi
 * @property bool $takes_cards
 * @property bool $takes_ewallet
 * @property string $cat_name
 * @property string $cat_coat
 * @property string|null $anything_else
 * @property string|null $client_note
 * @property-read Client $client
 * @property-read Collection<int, Washer> $washers
 * @property-read Collection<int, Service> $services
 */
class Shop extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['wifi' => 'boolean', 'takes_cards' => 'boolean', 'takes_ewallet' => 'boolean'];
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return HasMany<Washer, $this> */
    public function washers(): HasMany
    {
        return $this->hasMany(Washer::class)->orderBy('kg');
    }

    /** @return BelongsToMany<Service, $this> */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class)->withPivot('price_sen')->orderBy('services.id');
    }
}
