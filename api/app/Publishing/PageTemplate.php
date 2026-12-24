<?php

namespace App\Publishing;

use App\Models\Page;
use App\Pictures\Wish;
use App\Writing\FactSheet;
use Illuminate\Contracts\View\Factory;

/** Turns a page into the HTML that goes online. Prices, hours and the address come from the database, the sentences from the draft. */
final readonly class PageTemplate
{
    /** The wall behind the cat, so that the picture runs into the page. */
    private const array WALLS = ['sky blue' => '#a9d0ee', 'warm yellow' => '#f3d37a', 'coral red' => '#ee7d6b', 'mint green' => '#aee0c6', 'soft pink' => '#efc0c5'];

    public function __construct(private Factory $views) {}

    /** @param string|null $photo the address of the cat's picture */
    public function render(Page $page, ?string $photo = null): string
    {
        $sheet = FactSheet::of($page->shop);
        $copy = ($page->latestDraft ?? throw new \LogicException('A page without a draft can’t be printed.'))->pageCopy();

        return $this->views->make('page', [
            'copy' => $copy,
            'sheet' => $sheet,
            'prices' => $this->prices($sheet),
            'visit' => $this->visit($sheet),
            'wall' => self::WALLS[Wish::wallOf($page->shop->id)],
            'photo' => $photo,
            'address' => $page->shop->client->website.'/'.$page->shop->slug,
            'data' => $this->structuredData($page, $sheet),
        ])->render();
    }

    /** @return list<array{string, string}> */
    private function prices(FactSheet $sheet): array
    {
        $prices = [];
        foreach ($sheet->washers as $kg => $washer) {
            $prices[] = ["Washer, {$kg} kg", FactSheet::money($washer['sen'])];
        }
        $prices[] = ["Dryer, {$sheet->dryerMinutes} minutes", 'RM 1'];
        foreach ($sheet->services as $service) {
            $prices[] = ["{$service['name']}, {$service['unit']}", FactSheet::money($service['sen'])];
        }

        return $prices;
    }

    /** @return array<string, string> */
    private function visit(FactSheet $sheet): array
    {
        $lines = $sheet->lines();
        $extras = array_filter([
            $sheet->parkingBays > 0 ? "{$sheet->parkingBays} free parking bays" : null,
            $sheet->wifi ? 'free Wi-Fi' : null,
        ]);

        return array_filter([
            'Open' => ucfirst($lines['Open']),
            'Address' => "{$lines['Address']}, {$sheet->nearby}",
            'Pay with' => ucfirst($lines['Payment']),
            'Also here' => ucfirst(implode(' and ', $extras)),
        ]);
    }

    /**
     * The same facts for search engines (schema.org), so that Google can show the hours and the phone number.
     *
     * @return array<string, mixed>
     */
    private function structuredData(Page $page, FactSheet $sheet): array
    {
        $time = fn (int $minutes) => sprintf('%02d:%02d', intdiv($minutes, 60) % 24, $minutes % 60);

        return [
            '@context' => 'https://schema.org',
            '@type' => 'DryCleaningOrLaundry',
            'name' => $sheet->name,
            'url' => $page->shop->client->website.'/'.$page->shop->slug,
            'telephone' => $sheet->phone,
            'address' => [
                '@type' => 'PostalAddress',
                'streetAddress' => $sheet->street,
                'addressLocality' => $sheet->town,
                'addressRegion' => 'Johor',
                'addressCountry' => 'MY',
            ],
            'openingHoursSpecification' => [
                '@type' => 'OpeningHoursSpecification',
                'dayOfWeek' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'],
                'opens' => $time($sheet->opensAt),
                'closes' => $sheet->closesAt === 1440 ? '23:59' : $time($sheet->closesAt),
            ],
        ];
    }
}
