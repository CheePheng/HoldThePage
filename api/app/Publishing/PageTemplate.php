<?php

namespace App\Publishing;

use App\Models\Page;
use App\Writing\FactSheet;
use Illuminate\Contracts\View\Factory;

/** Turns a page into the HTML that goes online. Prices, hours and the address come from the database, the sentences from the draft. */
final readonly class PageTemplate
{
    public function __construct(private Factory $views) {}

    public function render(Page $page): string
    {
        $sheet = FactSheet::of($page->shop);
        $copy = ($page->latestDraft ?? throw new \LogicException('A page without a draft can’t be printed.'))->pageCopy();

        return $this->views->make('page', [
            'copy' => $copy,
            'sheet' => $sheet,
            'lines' => $sheet->lines(),
            'address' => $page->shop->client->website.'/'.$page->shop->slug,
            'data' => $this->structuredData($page, $sheet),
        ])->render();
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
