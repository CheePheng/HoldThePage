<?php

namespace Tests\Checks;

use App\Checking\Checker;
use App\Checking\Proof;
use App\Checking\Spotted;
use App\Checking\Verdict;
use App\Writing\FactSheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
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
    public function test_it_finds_a_mistake_and_marks_the_right_words(string $body, string $said, ?string $shouldBe, string $check): void
    {
        $verdict = $this->look($body);
        $mistakes = $verdict->mistakes();

        $this->assertCount(1, $mistakes, implode("\n", array_map(fn (Spotted $spot) => $spot->message, $verdict->spotted)));
        $this->assertSame([$check, $said, $shouldBe], [$mistakes[0]->check, $mistakes[0]->said, $mistakes[0]->shouldBe]);
        $this->assertSame($said, mb_substr($body, $mistakes[0]->at, $mistakes[0]->length));
        $this->assertFalse($verdict->passes());
    }

    /** @return iterable<string, array{string, string, string|null, string}> */
    public static function mistakes(): iterable
    {
        yield 'a price that doesn’t exist' => ['A 10 kg load costs RM 6.', 'RM 6', 'RM 5', 'prices'];
        yield 'a real price on the wrong size' => ['A 15 kg load costs RM 14.', 'RM 14', 'RM 8.50', 'prices'];
        yield 'one wrong price in a row of three' => ['It is RM 5 for 10 kg, RM 9.50 for 15 kg and RM 14 for 25 kg.', 'RM 9.50', 'RM 8.50', 'prices'];
        yield 'two swapped prices in a list' => ['Loads of 10 and 15 kg cost RM 5 and RM 14.', 'RM 14', 'RM 8.50', 'prices'];
        yield 'a service at the wrong price' => ['Wash and fold costs RM 5 per kg.', 'RM 5', 'RM 4', 'prices'];
        yield 'a price for nothing in particular' => ['Prices start at RM 3.', 'RM 3', null, 'prices'];
        yield 'closing too early' => ['We are open from 6 am to 11 pm.', '11 pm', 'midnight', 'hours'];
        yield 'opening too late' => ['The doors open at 7 am.', '7 am', '6 am', 'hours'];
        yield 'open all night' => ['Come at any time, we are open 24 hours.', '24 hours', null, 'hours'];
        yield 'a size it doesn’t have' => ['The 20 kg washer takes a duvet.', '20 kg', null, 'machines'];
        yield 'too many dryers' => ['Ten dryers are waiting.', 'Ten', '8', 'machines'];
        yield 'too few washers' => ['We have five washers.', 'five', '12', 'machines'];
        yield 'too few machines beside the dryers' => ['We have 8 machines, 8 dryers and a grey tabby.', '8', '12', 'machines'];
        yield 'too many of one size' => ['There are seven 10 kg washers.', 'seven', '6', 'machines'];
        yield 'a faster wash' => ['A wash takes 25 minutes.', '25 minutes', null, 'machines'];
        yield 'another phone number' => ['Call 07-555 0121.', '07-555 0121', '07-555 0112', 'contact'];
        yield 'another street' => ['Find us at 12 Jalan Stokin.', '12 Jalan Stokin', '12 Jalan Sabun', 'contact'];
        yield 'a year from nowhere' => ['Washing for Kluang since 2012.', '2012', null, 'numbers'];
        yield 'a service of another shop' => ['Ask for ironing at the counter.', 'ironing', null, 'offers'];
        yield 'cards' => ['You can pay by credit card.', 'credit card', null, 'offers'];
        yield 'staff who don’t exist' => ['Ask our friendly staff for help.', 'friendly staff', null, 'offers'];
        yield 'a place the AI made up' => ['We are a short walk from Kluang Mall.', 'Kluang Mall', null, 'names'];
        yield 'a promise' => ['The cheapest wash in town.', 'The cheapest', null, 'promises'];
        yield 'a placeholder' => ['Welcome to [Shop Name].', '[Shop Name]', null, 'leftovers'];
        yield 'the AI talking about its task' => ['As the fact sheet says, we wash.', 'fact sheet', null, 'leftovers'];
        yield 'curly quotes before the mistake' => ['“Stokin’s” favourite: a 10 kg load for RM 6.', 'RM 6', 'RM 5', 'prices'];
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

    private function look(string $body, ?FactSheet $sheet = null): Verdict
    {
        return $this->app->make(Checker::class)->check(new Proof(Sheets::plain($body), $sheet ?? Sheets::kluang()));
    }
}
