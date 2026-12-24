<?php

namespace App\Writing;

use App\Models\Service;
use App\Models\Shop;

/** Everything that is true about one shop. The AI writes from it, and the checks compare every draft with it. */
final readonly class FactSheet
{
    /**
     * @param  array<int, array{howMany: int, sen: int}>  $washers  by size in kg; 0 sen when the client forgot the price
     * @param  array<string, array{name: string, unit: string, sen: int}>  $services  by slug
     */
    public function __construct(
        public string $brand,
        public string $name,
        public string $town,
        public string $street,
        public string $nearby,
        public string $phone,
        public int $opensAt,
        public int $closesAt,
        public int $washMinutes,
        public array $washers,
        public int $dryers,
        public int $dryerMinutes,
        public int $parkingBays,
        public bool $wifi,
        public bool $cards,
        public bool $ewallet,
        public array $services,
        public string $catName,
        public string $catCoat,
        /** What the shop's manager wrote under "Anything else we should know?". */
        public ?string $more = null,
    ) {}

    public static function of(Shop $shop): self
    {
        return new self(
            brand: $shop->client->name,
            name: $shop->name,
            town: $shop->town,
            street: $shop->street,
            nearby: $shop->nearby,
            phone: $shop->phone,
            opensAt: $shop->opens_at,
            closesAt: $shop->closes_at,
            washMinutes: $shop->wash_minutes,
            washers: $shop->washers
                ->mapWithKeys(fn ($washer) => [$washer->kg => ['howMany' => $washer->how_many, 'sen' => $washer->price_sen ?? 0]])
                ->all(),
            dryers: $shop->dryers,
            dryerMinutes: $shop->dryer_minutes,
            parkingBays: $shop->parking_bays,
            wifi: $shop->wifi,
            cards: $shop->takes_cards,
            ewallet: $shop->takes_ewallet,
            services: $shop->services
                ->mapWithKeys(fn (Service $service) => [$service->slug => [
                    'name' => $service->name,
                    'unit' => $service->unit,
                    'sen' => (int) $service->pivot?->getAttribute('price_sen'),
                ]])
                ->all(),
            catName: $shop->cat_name,
            catCoat: $shop->cat_coat,
            more: $shop->anything_else,
        );
    }

    /**
     * What has to be known before anybody writes. Looking costs nothing; a page with a made-up price would.
     *
     * @return list<Gap>
     */
    public function gaps(): array
    {
        $gaps = [];
        foreach ($this->washers as $kg => $washer) {
            if ($washer['sen'] === 0) {
                $gaps[] = new Gap("price-{$kg}", 'Washers', "The fact sheet has no price for the {$kg} kg washer.", "What does a {$kg} kg load cost?");
            }
        }
        if (preg_match('/^0\d{1,2}-\d{3,4} \d{4}$/', $this->phone) !== 1) {
            $gaps[] = new Gap('phone', 'Phone', "The phone number {$this->phone} is too short.", 'What is the right phone number?');
        }

        return $gaps;
    }

    public function openAllDay(): bool
    {
        return $this->opensAt === 0 && $this->closesAt === 1440;
    }

    /**
     * The sheet as lines of label and value: for the prompt, and for the dashboard beside the draft.
     *
     * @return array<string, string>
     */
    public function lines(): array
    {
        $washers = [];
        foreach ($this->washers as $kg => $washer) {
            $washers[] = "{$washer['howMany']} of {$kg} kg (".($washer['sen'] === 0 ? 'no price' : self::money($washer['sen']).' a load').')';
        }
        $services = array_map(fn (array $service) => "{$service['name']} (".self::money($service['sen'])." {$service['unit']})", $this->services);
        $payment = array_keys(array_filter(['coins' => true, 'cards' => $this->cards, 'e-wallet' => $this->ewallet]));

        return array_filter([
            'Shop' => $this->name,
            'Address' => "{$this->street}, {$this->town}, Johor",
            'Nearby' => $this->nearby,
            'Phone' => $this->phone,
            'Open' => $this->openAllDay() ? 'every day, 24 hours' : 'every day, '.self::clock($this->opensAt).' to '.self::clock($this->closesAt),
            'Washers' => implode(', ', $washers),
            'Wash time' => "{$this->washMinutes} minutes",
            'Dryers' => "{$this->dryers}, RM 1 for {$this->dryerMinutes} minutes",
            'Services' => $services === [] ? 'none, self-service only' : implode(', ', $services),
            'Parking' => $this->parkingBays === 0 ? 'none' : "{$this->parkingBays} free bays",
            'Wi-Fi' => $this->wifi ? 'free' : 'none',
            'Payment' => count($payment) === 1 ? 'coins only' : implode(', ', $payment),
            'Shop cat' => "{$this->catName}, {$this->catCoat}",
            'Anything else' => $this->more,
        ]);
    }

    public function toText(): string
    {
        $lines = $this->lines();

        return implode("\n", array_map(fn (string $label) => "{$label}: {$lines[$label]}", array_keys($lines)));
    }

    public static function money(int $sen): string
    {
        return 'RM '.($sen % 100 === 0 ? (string) intdiv($sen, 100) : number_format($sen / 100, 2, '.', ''));
    }

    public static function clock(int $minutes): string
    {
        $minutes %= 1440;
        if ($minutes === 0) {
            return 'midnight';
        }
        if ($minutes === 720) {
            return 'noon';
        }
        $hour = intdiv($minutes, 60);
        $rest = $minutes % 60;

        return (($hour + 11) % 12 + 1).($rest === 0 ? '' : sprintf('.%02d', $rest)).($hour < 12 ? ' am' : ' pm');
    }
}
