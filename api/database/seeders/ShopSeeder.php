<?php

namespace Database\Seeders;

use App\Enums\PageStatus;
use App\Models\Client;
use App\Models\Page;
use App\Models\Prompt;
use App\Models\Service;
use App\Models\Shop;
use App\Pictures\Coat;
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

    /** What the managers wrote in the last field of the form, "Anything else we should know?". One per shop, in the same order. */
    private const array ANYTHING_ELSE = [
        'Sabun sits on the warm dryer and won’t move for anyone. Not even for us.',
        'Kopi follows anybody who smells of satay. He usually gets some.',
        'Stokin steals single socks. We keep her loot in a box by the door.',
        'Kapas sits in the window and counts the lorries on the roundabout. She always loses count.',
        'When school is out, half the children stop to wave at Butang. He never waves back.',
        'Tuala naps in empty laundry baskets. Look before you throw your towels in, he bites.',
        'Hujan means rain. She walks in when it rains, and so does everybody else.',
        'Benang turns his black ear to the washers when they start to spin.',
        'On market nights Poket comes home smelling of grilled fish. He won’t say from whom.',
        'Awan came to us inside a laundry bag. Nobody ever came back for the bag, or for her.',
        'Baldi means bucket. He fell into one on his first day here.',
        'Susu only drinks from a running tap. Somebody always turns it on for her.',
        'Cadar hides under bed sheets. If yours start to purr, that’s her.',
        'Pandan hates the spin cycle. She leaves the room just before it starts, and we don’t know how she knows.',
        'The postman brings Wangi a piece of string every week. She has a collection.',
        'When the fire engine drives out, Lembut is under the last dryer before the siren starts. He comes out for tuna.',
        'The fish seller across the road knows Kabus by name, and not because he pays.',
        'The football team washes its shirts here after every match. Ribut hides until they are in the washer. He can’t stand the smell.',
        'Roti folds his paws under and sits there like a loaf of bread. That’s how he got his name.',
        'Teh once walked across a white shirt with her wet paws. The owner framed it.',
        'Kaya lies down on any library book you open. She has never finished one.',
        'Santan lives in a box from the post office. He doesn’t fit, and he doesn’t care.',
        'Gula greets everybody at the door, even the neighbour’s dog. She means it.',
        'Halia sits in the laundry trolley and expects to be pushed. Most people push her.',
        'Serai hides hair ties behind the last washer. We found a whole jar of them, so we gave it to her.',
        'Kunyit knows when the chicken seller at the market packs up. She is there before he is done.',
        'Cili hunts the fluff that the dryers blow out. She has never caught any.',
        'Durian sheds so much that we could knit a second cat. Please empty the lint filter after him.',
        'Rambutan turned up in a parcel bag from the post office. Nobody had ordered her.',
        'Manggis has a basket with her name on it. Please don’t wash it. She will know.',
        'Nangka weighs as much as a small load. We put her on the scale once. She was not amused.',
        'Betik hits the washer door whenever she sees a soap bubble. The bubbles are winning.',
        'Ciku checks every pocket you empty and keeps the small coins. Ask her nicely.',
        'When the last bus has left, Belimbing walks past all the washers, one by one, like a night guard. Nobody asked her to.',
        'People forget their umbrellas here when the rain stops. Bulan sleeps on the pile, so wake her before you take yours.',
        'The firemen wash their blankets here. Bintang tests every blanket first. She is thorough.',
        'There is a patch of sun on our floor. Mentari lies in it all morning and moves when it moves. Step over her.',
        'Senja means dusk. We never see her before that.',
        'Embun presses her nose against the washer door until the glass fogs up. We wipe it every evening.',
        'Pelangi means rainbow. She is black. My husband named her.',
        'Guntur means thunder. When his bowl is empty you can hear him over the spin cycle.',
        'Kilat means lightning. He has never run, not even for dinner.',
        'Kacang lies down on ironed shirts and never on towels. We tried towels.',
        'Selimut means blanket. Open a dryer and he is inside before your laundry is out.',
        'Keropok can hear a bag of crisps being opened across the road. He will come and look at you.',
        'Bubur is on a diet. The clinic next door says so. Don’t believe him if he tells you otherwise.',
        'Cendol answers when you talk on the phone. He has opinions.',
        'Laksa can open the front door by himself. He has not learnt to close it.',
    ];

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

            // The same numbers in every database: the dashboard's addresses and the tests use them.
            $shop = Shop::query()->create([
                'id' => $i + 1,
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
                'cat_coat' => $pick(Coat::cases())->value,
                'anything_else' => self::ANYTHING_ELSE[$i % count(self::ANYTHING_ELSE)],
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
                'id' => $i + 1,
                'shop_id' => $shop->id,
                'prompt_id' => $prompt->id,
                'status' => PageStatus::New,
                'status_at' => now(),
            ]);
        }
    }
}
