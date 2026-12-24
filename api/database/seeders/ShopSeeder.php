<?php

namespace Database\Seeders;

use App\Enums\PageStatus;
use App\Models\Client;
use App\Models\Page;
use App\Models\Prompt;
use App\Models\Service;
use App\Models\Shop;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * An invented laundry chain. The towns are real, everything else is made up: the streets are called Soap, Sock and Bubble.
 * Seeded, so every run gives the same 48 shops.
 */
class ShopSeeder extends Seeder
{
    public const int SHOPS = 48;

    private const array TOWNS = ['Johor Bahru', 'Skudai', 'Masai', 'Pasir Gudang', 'Kulai', 'Senai', 'Pontian', 'Batu Pahat', 'Muar', 'Kluang',
        'Segamat', 'Kota Tinggi', 'Mersing', 'Tangkak', 'Yong Peng', 'Ayer Hitam', 'Simpang Renggam', 'Labis', 'Bekok', 'Parit Raja',
        'Gelang Patah', 'Ulu Tiram', 'Pagoh', 'Paloh'];

    private const array THINGS = ['Sabun', 'Stokin', 'Buih', 'Kapas', 'Tuala', 'Butang', 'Selimut', 'Kemeja', 'Benang', 'Poket', 'Ampaian', 'Baldi',
        'Berus', 'Seluar', 'Cadar', 'Langsir', 'Sidai', 'Penyepit', 'Wangi', 'Lembut', 'Bakul', 'Jemuran', 'Kerusi', 'Payung'];

    private const array NEARBY = ['opposite the wet market', 'next to the post office', 'behind the bus station', 'beside the primary school',
        'across from the food court', 'next to the fire station', 'opposite the football field', 'beside the public library',
        'next to the clinic', 'opposite the petrol station', 'on the corner by the roundabout', 'across from the night market'];

    private const array CATS = ['Sabun', 'Kopi', 'Stokin', 'Kapas', 'Butang', 'Tuala', 'Hujan', 'Benang', 'Poket', 'Awan', 'Baldi', 'Susu', 'Cadar',
        'Pandan', 'Wangi', 'Lembut', 'Kabus', 'Ribut', 'Roti', 'Teh', 'Kaya', 'Santan', 'Gula', 'Halia', 'Serai', 'Kunyit', 'Cili', 'Durian',
        'Rambutan', 'Manggis', 'Nangka', 'Betik', 'Ciku', 'Belimbing', 'Bulan', 'Bintang', 'Mentari', 'Senja', 'Embun', 'Pelangi',
        'Guntur', 'Kilat', 'Kacang', 'Selimut', 'Keropok', 'Bubur', 'Cendol', 'Laksa'];

    private const array COATS = ['a grey tabby', 'an orange tabby', 'a black cat with white paws', 'a white cat with one black ear', 'a calico',
        'a black and white cat', 'a brown tabby with a white chest', 'a ginger and white cat', 'a smoky grey cat', 'a tortoiseshell',
        'a cream cat', 'a black cat'];

    private const array HOURS = [[0, 1440], [360, 1440], [420, 1380], [480, 1320], [390, 1410], [450, 1350], [360, 1380], [420, 1440]];

    /** Sizes in kg, each with its usual price in sen. */
    private const array WASHERS = [
        [10 => 500, 15 => 800],
        [10 => 550, 15 => 800, 25 => 1400],
        [9 => 500, 14 => 700, 20 => 1100],
        [12 => 600, 18 => 950, 27 => 1500],
        [8 => 450, 16 => 850],
    ];

    /** Name, unit, lowest and highest price in sen. */
    private const array SERVICES = [
        'wash-and-fold' => ['Wash and fold', 'per kg', 350, 500],
        'ironing' => ['Ironing', 'a piece', 250, 400],
        'shoe-wash' => ['Shoe wash', 'a pair', 1200, 1800],
        'pickup' => ['Pickup and delivery', 'a trip', 500, 1000],
        'dry-cleaning' => ['Dry cleaning', 'a piece', 1200, 2000],
    ];

    public function run(int $shops = self::SHOPS): void
    {
        $dice = new Randomizer(new Mt19937(48));
        $pick = fn (array $from) => $from[$dice->getInt(0, count($from) - 1)];
        $prompt = Prompt::query()->orderByDesc('version')->firstOrFail();
        $client = Client::query()->firstOrCreate(['name' => 'Wet Cat Laundry'], ['website' => 'https://wetcat.test']);
        $services = collect(self::SERVICES)->map(fn (array $service, string $slug) => Service::query()
            ->firstOrCreate(['slug' => $slug], ['name' => $service[0], 'unit' => $service[1]]));

        for ($i = 0; $i < $shops; $i++) {
            $town = self::TOWNS[$i % 24];
            $round = intdiv($i, 24);
            // The first shop in a town has its name, later ones the name of a (made-up) neighbourhood.
            $name = 'Wet Cat '.($round === 0 ? $town : 'Taman '.self::THINGS[($i * 7 + $round) % 24].($round > 1 ? " {$round}" : ''));
            [$opens, $closes] = $pick(self::HOURS);

            $shop = Shop::query()->create([
                'client_id' => $client->id,
                'slug' => Str::slug(Str::after($name, 'Wet Cat ').($round > 0 ? " {$town}" : '')).($round > 1 ? "-{$i}" : ''),
                'name' => $name,
                'town' => $town,
                'street' => $dice->getInt(1, 98).' Jalan '.self::THINGS[($i * 5 + 3 + $round) % 24],
                'nearby' => $pick(self::NEARBY),
                'phone' => sprintf('07-555 %04d', 100 + $i % 9900),
                'opens_at' => $opens,
                'closes_at' => $closes,
                'wash_minutes' => $pick([28, 30, 32, 35, 38]),
                'dryers' => $dice->getInt(4, 12),
                'dryer_minutes' => $dice->getInt(5, 8),
                'parking_bays' => $pick([0, 0, 3, 4, 5, 6, 8, 10, 12]),
                'wifi' => $dice->getInt(0, 1) === 1,
                'takes_cards' => $dice->getInt(1, 10) <= 4,
                'takes_ewallet' => $dice->getInt(1, 10) <= 7,
                'cat_name' => self::CATS[$i % count(self::CATS)],
                'cat_coat' => $pick(self::COATS),
            ]);

            $washers = [];
            foreach ($pick(self::WASHERS) as $kg => $sen) {
                $washers[] = ['kg' => $kg, 'how_many' => $dice->getInt(2, 6), 'price_sen' => $sen + 50 * $dice->getInt(0, 2)];
            }
            $shop->washers()->createMany($washers);

            $offered = [];
            foreach ((array) $dice->pickArrayKeys(self::SERVICES, $dice->getInt(1, 4)) as $slug) {
                [, , $low, $high] = self::SERVICES[$slug];
                $offered[$services[$slug]->id] = ['price_sen' => $low + 50 * $dice->getInt(0, intdiv($high - $low, 50))];
            }
            // Every fifth shop is self-service only.
            $shop->services()->attach($i % 5 === 4 ? [] : $offered);

            Page::query()->create([
                'shop_id' => $shop->id,
                'prompt_id' => $prompt->id,
                'status' => PageStatus::New,
                'status_at' => now(),
            ]);
        }
    }
}
