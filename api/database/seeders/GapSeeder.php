<?php

namespace Database\Seeders;

use App\Models\Shop;
use Illuminate\Database\Seeder;

/** Every client's list has holes. These two shops have one each, and the answer is in the client's mail. */
class GapSeeder extends Seeder
{
    public function run(): void
    {
        $muar = Shop::query()->where('slug', 'muar')->firstOrFail();
        $muar->update(['client_note' => 'Sorry, I forgot that one! In Muar a 15 kg load is RM 9.']);
        $muar->washers()->where('kg', 15)->update(['price_sen' => null]);

        Shop::query()->where('slug', 'taman-benang-skudai')->firstOrFail()
            ->update(['phone' => '07-555 125', 'client_note' => 'Oh no, there is a zero missing. It is 07-555 0125.']);
    }
}
