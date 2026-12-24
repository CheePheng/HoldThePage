<?php

namespace Tests\Support;

use App\Writing\FactSheet;
use App\Writing\PageCopy;

/** One shop and one good page about it, for tests to bend. */
final class Sheets
{
    /** @param array<string, mixed> $changes */
    public static function kluang(array $changes = []): FactSheet
    {
        return new FactSheet(...[
            'brand' => 'Wet Cat Laundry', 'name' => 'Wet Cat Kluang', 'town' => 'Kluang', 'street' => '12 Jalan Sabun',
            'nearby' => 'opposite the wet market', 'phone' => '07-555 0112', 'opensAt' => 360, 'closesAt' => 1440, 'washMinutes' => 32,
            'washers' => [10 => ['howMany' => 6, 'sen' => 500], 15 => ['howMany' => 4, 'sen' => 850], 25 => ['howMany' => 2, 'sen' => 1400]],
            'dryers' => 8, 'dryerMinutes' => 6, 'parkingBays' => 4, 'wifi' => true, 'cards' => false, 'ewallet' => true,
            'services' => ['wash-and-fold' => ['name' => 'Wash and fold', 'unit' => 'per kg', 'sen' => 400]],
            'catName' => 'Stokin', 'catCoat' => 'a grey tabby', ...$changes,
        ]);
    }

    /** @param array<string, string> $changes field => text */
    public static function page(array $changes = []): PageCopy
    {
        $copy = PageCopy::fromArray(self::answer());
        foreach ($changes as $field => $text) {
            $copy = $copy->with($field, $text);
        }

        return $copy;
    }

    /** A page that states no fact at all, except the one put in. */
    public static function plain(string $body): PageCopy
    {
        return PageCopy::fromArray([
            'title' => 'Laundry in Kluang', 'description' => 'A laundry.', 'headline' => 'Laundry', 'intro' => 'Hello.',
            'sections' => [['heading' => 'Washing', 'body' => $body]],
            'questions' => [['question' => 'Is this a laundry?', 'answer' => 'Yes.']],
        ]);
    }

    /** @return array<string, mixed> what the AI would send for this shop when it does everything right */
    public static function answer(): array
    {
        return [
            'title' => 'Self-service laundry in Kluang | Wet Cat',
            'description' => 'Wash and dry at 12 Jalan Sabun, Kluang, opposite the wet market. Open every day from 6 am to midnight.',
            'headline' => 'Stokin watches the washers in Kluang',
            'intro' => 'Stokin, a grey tabby, sleeps on the dryers at 12 Jalan Sabun. The shop is opposite the wet market and opens at 6 am, before the stalls do.',
            'sections' => [
                ['heading' => 'Three sizes of washers', 'body' => 'A 10 kg load costs RM 5 and a 15 kg load RM 8.50. The biggest washer takes 25 kg for RM 14. A wash takes 32 minutes.'],
                ['heading' => 'Eight dryers', 'body' => 'RM 1 dries for 6 minutes. There are 8 dryers, so bring the wet blankets too. You pay with coins or an e-wallet.'],
                ['heading' => 'No time to fold?', 'body' => 'Leave it with us. Wash and fold costs RM 4 per kg. There are 4 parking bays in front of the shop and free Wi-Fi inside.'],
            ],
            'questions' => [
                ['question' => 'When are you open?', 'answer' => 'Every day from 6 am to midnight.'],
                ['question' => 'Do you take cards?', 'answer' => 'No, we don’t take cards. Bring coins or use an e-wallet.'],
                ['question' => 'How do I reach you?', 'answer' => 'Call 07-555 0112, or come to 12 Jalan Sabun in Kluang.'],
            ],
        ];
    }
}
