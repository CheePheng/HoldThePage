<?php

namespace Tests\Checks;

use App\Checking\Checker;
use App\Checking\Proof;
use App\Checking\Spotted;
use App\Checking\Verdict;
use App\Writing\FactSheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\Sheets;
use Tests\TestCase;

final class CheckerTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_page_that_agrees_with_its_facts_passes(): void
    {
        $verdict = $this->app->make(Checker::class)->check(new Proof(Sheets::page(), Sheets::kluang()));

        $this->assertSame([], array_map(fn (Spotted $spot) => $spot->message, $verdict->spotted));
        $this->assertTrue($verdict->passes());
        $this->assertSame(100, $verdict->score);
    }

    #[DataProvider('mistakes')]
    public function test_it_finds_a_mistake_and_marks_the_right_words(string $body, string $said, ?string $shouldBe, string $check, ?FactSheet $sheet = null): void
    {
        $verdict = $this->look($body, $sheet);
        $mistakes = $verdict->mistakes();

        $this->assertCount(1, $mistakes, implode("\n", array_map(fn (Spotted $spot) => $spot->message, $verdict->spotted)));
        $this->assertSame([$check, $said, $shouldBe], [$mistakes[0]->check, $mistakes[0]->said, $mistakes[0]->shouldBe]);
        $this->assertSame($said, mb_substr($body, $mistakes[0]->at, $mistakes[0]->length));
        $this->assertFalse($verdict->passes());
    }

    /** @return iterable<string, array{0: string, 1: string, 2: string|null, 3: string, 4?: FactSheet}> */
    public static function mistakes(): iterable
    {
        yield 'a price that doesn’t exist' => ['A 10 kg load costs RM 6.', 'RM 6', 'RM 5', 'prices'];
        yield 'a real price on the wrong size' => ['A 15 kg load costs RM 14.', 'RM 14', 'RM 8.50', 'prices'];
        yield 'one wrong price in a row of three' => ['It is RM 5 for 10 kg, RM 9.50 for 15 kg and RM 14 for 25 kg.', 'RM 9.50', 'RM 8.50', 'prices'];
        yield 'two swapped prices in a list' => ['Loads of 10 and 15 kg cost RM 5 and RM 14.', 'RM 14', 'RM 8.50', 'prices'];
        yield 'a service at the wrong price' => ['Wash and fold costs RM 5 per kg.', 'RM 5', 'RM 4', 'prices'];
        yield 'a price for nothing in particular' => ['Prices start at RM 3.', 'RM 3', null, 'prices'];
        yield 'a wrong price beside washers without a size' => ['Washers from RM 5 and dryers from RM 2.', 'RM 2', 'RM 1', 'prices'];
        yield 'the price of something else for the washers' => ['Washers from RM 4 and dryers from RM 1.', 'RM 4', 'RM 5', 'prices'];
        yield 'closing too early' => ['We are open from 6 am to 11 pm.', '11 pm', 'midnight', 'hours'];
        yield 'opening too late' => ['The doors open at 7 am.', '7 am', '6 am', 'hours'];
        yield 'open all night' => ['Come at any time, we are open 24 hours.', '24 hours', null, 'hours'];
        yield 'a size it doesn’t have' => ['The 20 kg washer takes a duvet.', '20 kg', null, 'machines'];
        yield 'too many dryers' => ['Ten dryers are waiting.', 'Ten', '8', 'machines'];
        yield 'too few washers' => ['We have five washers.', 'five', '12', 'machines'];
        yield 'too few machines beside the dryers' => ['We have 8 machines, 8 dryers and a grey tabby.', '8', '12', 'machines'];
        yield 'too many of one size' => ['There are seven 10 kg washers.', 'seven', '6', 'machines'];
        yield 'a faster wash' => ['A wash takes 25 minutes.', '25 minutes', '32 minutes', 'machines'];
        yield 'another phone number' => ['Call 07-555 0121.', '07-555 0121', '07-555 0112', 'contact'];
        yield 'another street' => ['Find us at 12 Jalan Stokin.', '12 Jalan Stokin', '12 Jalan Sabun', 'contact'];
        yield 'a year from nowhere' => ['Washing for Kluang since 2012.', '2012', null, 'numbers'];
        yield 'a service of another shop' => ['Ask for ironing at the counter.', 'ironing', null, 'offers'];
        yield 'cards' => ['You can pay by credit card.', 'credit card', null, 'offers'];
        yield 'staff who don’t exist' => ['Ask our friendly staff for help.', 'friendly staff', null, 'offers'];
        yield 'a place the AI made up' => ['Ask at Kluang Garden Centre.', 'Kluang Garden Centre', null, 'names'];
        yield 'a promise' => ['The cheapest wash in town.', 'The cheapest', null, 'promises'];
        yield 'a placeholder' => ['Welcome to [Shop Name].', '[Shop Name]', null, 'leftovers'];
        yield 'the AI talking about its task' => ['As the fact sheet says, we wash.', 'fact sheet', null, 'leftovers'];
        yield 'curly quotes before the mistake' => ['“Stokin’s” favourite: a 10 kg load for RM 6.', 'RM 6', 'RM 5', 'prices'];

        yield 'the wrong side of the street' => ['You find us next to the wet market.', 'next to the wet market', 'opposite the wet market', 'nearby'];
        yield 'behind it, not opposite' => ['The shop is right behind the market.', 'behind the market', 'opposite the wet market', 'nearby'];
        yield 'another kind of market' => ['We are opposite the night market.', 'opposite the night market', 'opposite the wet market', 'nearby'];
        yield 'the neighbour of another shop' => ['Look for us beside the bus station.', 'beside the bus station', 'opposite the wet market', 'nearby'];
        yield 'a neighbour nobody mentioned' => ['There is a petrol station down the road.', 'petrol station down the road', null, 'nearby'];
        yield 'a clinic next door' => ['The clinic next door opens at 6 am too.', 'clinic next door', null, 'nearby'];

        yield 'the coat of another cat' => ['Stokin is a brown tabby.', 'a brown tabby', 'a grey tabby', 'cat'];
        yield 'another kind of cat' => ['Our calico sleeps on the dryers.', 'calico', 'grey tabby', 'cat'];
        yield 'a colour after the name' => ['Stokin is black, and so are half your socks.', 'black', null, 'cat'];
        yield 'paws of another colour' => ['Stokin puts her white paws on the glass.', 'white paws', null, 'cat'];
        yield 'the colour of the ear for the whole cat' => ['Kopi is a black cat.', 'a black cat', 'a white cat', 'cat', self::kopi()];
        yield 'a he who is a she' => ['Stokin steals single socks, and he keeps them.', 'he', 'she', 'cat', self::thief()];
        yield 'a typing error in the name' => ['Stokim steals single socks.', 'Stokim', 'Stokin', 'cat', self::thief()];
        yield 'another name at the start' => ['Milo, our cat, steals single socks.', 'Milo', 'Stokin', 'cat', self::thief()];

        yield 'closed on a day' => ['Closed on Fridays.', 'Closed on Fridays', null, 'hours'];
        yield 'not on Sundays' => ['We are open every day except Sunday.', 'except Sunday', null, 'hours'];
        yield 'a short week' => ['Open Monday to Saturday.', 'Monday to Saturday', null, 'hours'];
        yield 'six days' => ['Open six days a week.', 'six days a week', null, 'hours'];
        yield 'opening when it closes' => ['The shop opens at midnight.', 'midnight', '6 am', 'hours'];
        yield 'closing when it opens' => ['We are open until 6 am.', '6 am', 'midnight', 'hours'];

        yield 'the number of one size for all of them' => ['There are 6 washers.', '6', '12', 'machines'];
        yield 'the number of another size' => ['Four washers take 10 kg each.', 'Four', '6', 'machines'];
        yield 'a number before a size, without the word washer' => ['Two of them take 15 kg.', 'Two', '4', 'machines'];
        yield 'a size that isn’t the biggest' => ['The biggest washer takes 15 kg.', '15 kg', '25 kg', 'machines'];
        yield 'a size that isn’t the smallest' => ['Our smallest machine holds 15 kg.', '15 kg', '10 kg', 'machines'];
        yield 'the time of the dryer for a wash' => ['A wash takes 6 minutes.', '6 minutes', '32 minutes', 'machines'];
        yield 'the time of a wash for the dryer' => ['RM 1 dries for 32 minutes.', '32 minutes', '6 minutes', 'machines'];
        yield 'room for too many cars' => ['There is room for 8 cars.', '8', '4', 'machines'];

        yield 'a price per kilo that is per load' => ['The 10 kg washer costs RM 5 per kg.', 'per kg', 'a load', 'prices'];
        yield 'a service by the piece that is by weight' => ['Wash and fold costs RM 4 a piece.', 'a piece', 'per kg', 'prices'];

        yield 'no Wi-Fi where there is some' => ['There is no Wi-Fi.', 'no Wi-Fi', null, 'denied'];
        yield 'no parking where there is some' => ['We don’t have parking.', 'don’t have parking', null, 'denied'];
        yield 'coins only where wallets work' => ['The machines take coins only.', 'coins only', null, 'denied'];
        yield 'no folding where there is some' => ['We don’t offer wash and fold.', 'don’t offer wash and fold', null, 'denied'];
        yield 'parking that costs money' => ['There is paid parking outside.', 'paid parking', null, 'offers'];
        yield 'a wash for nothing' => ['Your first wash is free.', 'first wash is free', null, 'offers'];
        yield 'something for sale' => ['We sell detergent at the door.', 'sell detergent', null, 'offers'];
        yield 'a table nobody has' => ['Use our folding tables.', 'folding tables', null, 'offers'];
        yield 'a toilet nobody has' => ['There is a toilet at the back.', 'toilet', null, 'offers'];
        yield 'the same day' => ['Wash and fold is ready the same day.', 'same day', null, 'offers'];
        yield 'a repair' => ['We do small repairs too.', 'repairs', null, 'offers'];
        yield 'staff at all hours' => ['Our friendly team is always here to help.', 'Our friendly team', null, 'offers'];

        yield 'the only one' => ['We are the only laundry in Kluang.', 'the only laundry', null, 'promises'];
        yield 'a family' => ['We are a family-run shop.', 'family-run', null, 'promises'];

        yield 'something new beside the services' => ['Wash and fold and fabric repair are also provided at RM 4 per kg.', 'fabric repair', null, 'extras'];
        yield 'something new at the end of a list' => ['We have 12 washers, free Wi-Fi, and a coffee corner for everybody.', 'coffee corner', null, 'extras'];
        yield 'something new with a price' => ['Wash and fold is RM 4 per kg and steam cleaning is RM 5 a load.', 'steam cleaning', null, 'extras'];
        yield 'a new way to pay' => ['We accept coins, e-wallets, and bank transfers.', 'bank transfers', null, 'extras'];
        yield 'cash is more than coins' => ['We accept coins, e-wallets, and cash.', 'cash', null, 'offers'];
        yield 'a fee for paying' => ['You can pay by e-wallet for a small fee.', 'for a small fee', null, 'offers'];
        yield 'a price for a unit nobody knows' => ['Wash and fold costs RM 4 per full basket.', 'per full basket', 'per kg', 'prices'];
    }

    #[DataProvider('fine')]
    public function test_it_leaves_true_sentences_alone(string $body, FactSheet $sheet): void
    {
        $verdict = $this->look($body, $sheet);

        $this->assertSame([], array_map(fn (Spotted $spot) => $spot->message, $verdict->mistakes()));
    }

    /** @return iterable<string, array{string, FactSheet}> */
    public static function fine(): iterable
    {
        $sheet = Sheets::kluang();
        yield 'the cat’s own story' => ['Kacang only sleeps on ironed shirts. She was offered towels.', Sheets::kluang([
            'catName' => 'Kacang', 'more' => 'Kacang lies down on ironed shirts and never on towels. We tried towels.',
        ])];
        yield 'prices in a list' => ['Washers for 10, 15 and 25 kg cost RM 5, RM 8.50 and RM 14.', $sheet];
        yield 'price before the size' => ['It’s RM 5 for 10 kg, RM 8.50 for 15 kg and RM 14 for 25 kg.', $sheet];
        yield 'one price for a row of sizes' => ['Washers for 10, 15 and 25 kg start at RM 5.', $sheet];
        yield 'drying beside washing' => ['For RM 5 you wash 10 kg, and drying starts at RM 1.', $sheet];
        yield 'price of drying' => ['Drying costs RM 1 for 6 minutes.', $sheet];
        yield 'all machines together' => ['There are 12 washers and 8 dryers, 20 machines in all.', $sheet];
        yield 'saying no' => ['There is no ironing here, and we don’t take cards.', $sheet];
        yield 'saying no afterwards' => ['Cards are not accepted.', $sheet];
        yield 'using some of the machines' => ['Sort dark and light, then fill two washers at once.', $sheet];
        yield 'open till midnight' => ['We close at midnight.', $sheet];
        yield 'open all day' => ['We are open 24 hours, day and night.', Sheets::kluang(['opensAt' => 0, 'closesAt' => 1440])];
        yield 'no parking' => ['There is no parking at the shop.', Sheets::kluang(['parkingBays' => 0])];
        yield 'every day' => ['Open 7 days a week.', $sheet];
        yield 'best clothes' => ['Ironing isn’t offered, so hang up your best outfits.', $sheet];
        yield 'a snack from next door' => ['Grab a snack at the wet market while you wait.', $sheet];
        yield 'machines beside dryers' => ['We have 12 machines, 8 dryers and a grey tabby.', $sheet];
        yield 'machines for drying' => ["For drying, we have {$sheet->dryers} machines.", $sheet];
        yield 'JB' => ['A laundry in JB.', Sheets::kluang(['town' => 'Johor Bahru'])];
        yield 'the cat' => ['Our cat Stokin says hello.', $sheet];

        yield 'the neighbour in other words' => ['Across from the market you see our sign, right by the wet market.', $sheet];
        yield 'inside the shop' => ['The door is next to the dryers. Park behind the shop, and wait by the window.', $sheet];
        yield 'school shoes and gym clothes' => ['Bring school shoes, gym clothes and hotel towels.', $sheet];
        yield 'a neighbour from the manager’s line' => ['The clinic next door says that Bubur is on a diet.', Sheets::kluang([
            'catName' => 'Bubur', 'nearby' => 'next to the clinic', 'more' => 'Bubur is on a diet. The clinic next door says so. Don’t believe him if he tells you otherwise.',
        ])];
        yield 'a corner' => ['Turn right at the roundabout. We are next to the roundabout, on the corner.', Sheets::kluang(['nearby' => 'on the corner by the roundabout'])];
        yield 'coats that agree' => ['Stokin is a grey tabby. The grey cat sits on black shirts and white sheets.', $sheet];
        yield 'both colours' => ['Kopi, a white cat with one black ear, likes satay. His black ear moves.', self::kopi()];
        yield 'a colour from the manager’s line' => ['Pelangi is black.', Sheets::kluang(['catName' => 'Pelangi', 'catCoat' => 'a black cat', 'more' => 'Pelangi means rainbow. She is black. My husband named her.'])];
        yield 'dark and light' => ['Sort black and white things first. A white coat needs a warm wash.', $sheet];
        yield 'she and her' => ['Stokin steals single socks. She keeps her loot in a box.', self::thief()];
        yield 'somebody else’s he' => ['Kunyit knows when the chicken seller packs up. She is there before he is done.', Sheets::kluang([
            'catName' => 'Kunyit', 'more' => 'Kunyit knows when the chicken seller at the market packs up. She is there before he is done.',
        ])];
        yield 'somebody else’s he in the same sentence' => ['Kunyit knows when the chicken seller packs up, and she is there before he is done.', Sheets::kluang([
            'catName' => 'Kunyit', 'more' => 'Kunyit knows when the chicken seller at the market packs up. She is there before he is done.',
        ])];
        yield 'a word that looks like the name' => ['The tea is not Teh.', Sheets::kluang(['catName' => 'Teh'])];

        yield 'when it is closed' => ['We are closed from midnight to 6 am.', $sheet];
        yield 'open and close' => ['We open at 6 am and close at midnight, on Sundays and public holidays too.', $sheet];
        yield 'a weekend' => ['A weekend of laundry fits in here.', $sheet];

        yield 'the number of each size' => ['There are six washers for 10 kg, four for 15 kg and two for 25 kg.', $sheet];
        yield 'all of them and the biggest' => ['We have 12 washers, and the biggest takes 25 kg.', $sheet];
        yield 'one size by name' => ['Two washers take 25 kg.', $sheet];
        yield 'up to a size' => ['The smallest washer takes up to 10 kg, the largest up to 25 kg.', $sheet];
        yield 'laundry has nothing to do with drying' => ['Come back in 32 minutes for your laundry.', $sheet];
        yield 'washing and drying in one sentence' => ['A wash takes 32 minutes, and RM 1 dries for 6 minutes.', $sheet];

        yield 'each price with its unit' => ['The 10 kg washer costs RM 5 a load. Wash and fold is RM 4 per kg, or RM 4 for a kilo.', $sheet];
        yield 'the price for a load of a size' => ['It’s RM 5 for each 10 kg load.', $sheet];

        yield 'free parking and free Wi-Fi' => ['Parking and Wi-Fi are free. Feel free to look around.', $sheet];
        yield 'not only' => ['We take not only coins but also e-wallets.', $sheet];
        yield 'no charge' => ['There is no charge for the Wi-Fi, and no need to pay for parking.', $sheet];
        yield 'coins only, and it is true' => ['We take coins only.', Sheets::kluang(['ewallet' => false])];
        yield 'an empty pocket' => ['You can pay with no coins in your pocket, by e-wallet.', $sheet];
        yield 'no cards but wallets' => ['We don’t take cards, but you can pay with an e-wallet or coins.', $sheet];
        yield 'something the manager wrote about' => ['Halia sits in the laundry trolley and expects to be pushed.', Sheets::kluang([
            'catName' => 'Halia', 'more' => 'Halia sits in the laundry trolley and expects to be pushed. Most people push her.',
        ])];
        yield 'the one rule' => ['The only rule is to empty your pockets.', $sheet];
        yield 'new shoes, not new machines' => ['Shoe washing keeps your sneakers looking brand new, and it is hassle-free. Free pickup? No.', Sheets::kluang([
            'services' => ['shoe-wash' => ['name' => 'Shoe wash', 'unit' => 'a pair', 'sen' => 1500], 'pickup' => ['name' => 'Pickup and delivery', 'unit' => 'a trip', 'sen' => 500]],
        ])];
        yield 'a hassle-free pickup' => ['We offer hassle-free pickup.', Sheets::kluang(['services' => ['pickup' => ['name' => 'Pickup and delivery', 'unit' => 'a trip', 'sen' => 500]]])];
        yield 'when it suits you' => ['Come whenever it suits you best.', $sheet];
        yield 'somebody folds' => ['Too busy to DIY? Let our team do the folding.', $sheet];
        yield 'everything on the sheet in one list' => ['We offer washers, dryers, wash and fold, four parking bays, free Wi-Fi and a cat.', $sheet];
        yield 'what else comes with washing' => ['There is room for you and your basket, and plenty of time for the wet market.', $sheet];
        yield 'both ways to pay' => ['We accept coins and e-wallets, and there is no extra fee.', $sheet];
    }

    /** @return iterable<string, array{string, string, bool, FactSheet}> */
    public static function answers(): iterable
    {
        $sheet = Sheets::kluang();
        yield 'yes to parking' => ['Is there parking?', 'Yes, right outside.', true, $sheet];
        yield 'no to parking that exists' => ['Is there parking?', 'No, please walk.', false, $sheet];
        yield 'yes to cards it doesn’t take' => ['Do you take cards?', 'Yes, all of them.', false, $sheet];
        yield 'no to cards' => ['Do you take cards?', 'No.', true, $sheet];
        yield 'yes to a service it doesn’t have' => ['Can I leave my shirts for ironing?', 'Yes, until the evening.', false, $sheet];
        yield 'no to paying' => ['Do I have to pay for parking?', 'No, it’s free.', true, $sheet];
        yield 'no to only' => ['Can I only pay by card?', 'No, coins work as well.', true, Sheets::kluang(['cards' => true])];
        yield 'no to a price' => ['Is there a charge for Wi-Fi?', 'No.', true, $sheet];
    }

    #[DataProvider('answers')]
    public function test_a_yes_or_no_has_to_agree_with_the_question(string $question, string $answer, bool $right, FactSheet $sheet): void
    {
        $copy = Sheets::plain('Hello.')->with('questions.0.question', $question)->with('questions.0.answer', $answer);
        $mistakes = $this->app->make(Checker::class)->check(new Proof($copy, $sheet))->mistakes();

        $this->assertCount($right ? 0 : 1, $mistakes, implode("\n", array_map(fn (Spotted $spot) => $spot->message, $mistakes)));
    }

    public function test_the_town_of_another_shop_in_the_title_is_a_mistake(): void
    {
        $copy = Sheets::plain('Hello.')->with('title', 'Laundry in Muar');

        $this->assertSame(['Muar'], array_map(fn (Spotted $spot) => $spot->said, $this->app->make(Checker::class)->check(new Proof($copy, Sheets::kluang()))->mistakes()));
    }

    private static function thief(): FactSheet
    {
        return Sheets::kluang(['more' => 'Stokin steals single socks. We keep her loot in a box by the door.']);
    }

    private static function kopi(): FactSheet
    {
        return Sheets::kluang(['catName' => 'Kopi', 'catCoat' => 'a white cat with one black ear', 'more' => 'Kopi follows anybody who smells of satay. He usually gets some.']);
    }

    public function test_a_shop_with_a_story_about_shirts_still_has_no_ironing(): void
    {
        $sheet = Sheets::kluang(['catName' => 'Kacang', 'more' => 'Kacang lies down on ironed shirts and never on towels. We tried towels.']);

        $this->assertCount(1, $this->look('Your shirts and towels come back ironed.', $sheet)->mistakes());
        $this->assertCount(1, $this->look('Kacang is here, and so is our ironing service.', $sheet)->mistakes());
    }

    public function test_the_opening_has_to_use_what_the_manager_wrote(): void
    {
        $sheet = Sheets::kluang(['more' => 'Stokin steals single socks. We keep his loot in a box.']);
        $checker = $this->app->make(Checker::class);
        $says = fn (string $intro) => array_column($checker->check(new Proof(Sheets::page(['intro' => $intro]), $sheet))->rows(), 'check');

        $this->assertContains('story', $says('Stokin lives here. The shop is opposite the wet market.'));
        $this->assertNotContains('story', $says('One sock missing? Stokin steals them, and we keep what he stole.'));
    }

    /** "Senja means dusk" has one word that says anything, and half a joke word by word is enough of it. */
    #[TestWith(['Senja means dusk. We never see her before that.', 'You won’t see Senja here before dusk.'])]
    #[TestWith(['Senja means dusk. We never see her before that.', 'Senja? We never see her before that.'])]
    #[TestWith(['Kilat means lightning. He has never run, not even for dinner.', 'Kilat has never run, not even for dinner.'])]
    public function test_a_short_line_of_the_manager_is_enough_too(string $line, string $intro): void
    {
        $sheet = Sheets::kluang(['more' => $line, 'catName' => strtok($line, ' ')]);
        $story = fn (string $intro) => array_column($this->app->make(Checker::class)->check(new Proof(Sheets::page(['headline' => 'Laundry', 'intro' => $intro]), $sheet))->rows(), 'check');

        $this->assertNotContains('story', $story($intro));
        $this->assertContains('story', $story("{$sheet->catName} is here before you are."));
    }

    private function look(string $body, ?FactSheet $sheet = null): Verdict
    {
        return $this->app->make(Checker::class)->check(new Proof(Sheets::plain($body), $sheet ?? Sheets::kluang()));
    }
}
