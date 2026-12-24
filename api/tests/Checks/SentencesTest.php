<?php

namespace Tests\Checks;

use App\Checking\Checker;
use App\Checking\Proof;
use App\Models\Shop;
use App\Writing\FactSheet;
use App\Writing\PageCopy;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sentences that somebody else wrote to get past the checks (sentences.jsonl), each on the page of one of the 48 shops. They
 * were made to find holes, so how many of them are found says nothing about real pages: checks:measure does that.
 */
final class SentencesTest extends TestCase
{
    use RefreshDatabase;

    /** What no rule here can see, by kind or by sentence, and why. */
    private const array NOT_FOUND = [
        'cat-story' => 'a changed detail in the manager’s own story',
        'rules-invented' => 'house rules can be about anything',
        'There are more dryers than washers here.' => 'a comparison without numbers',
        'The dryers run for as long as you like for RM 1.' => 'no number at all',
        'We close late in the evening and open again at breakfast.' => 'no time of day',
        'Your wash is done in half an hour.' => 'close enough to 32 minutes for a remark',
        'You need coins for every machine.' => 'good advice, where cards work too',
        'Payment is by coin.' => 'the same',
        'One washer takes 25 kg.' => 'each of the four does',
    ];

    /** True, but held on purpose: what isn't on the fact sheet doesn't belong on the page. */
    private const array HELD_ANYWAY = [
        'If you start a wash by 11 pm, you are done before midnight.' => 'a time the client never gave',
        'Ribut takes the chair and you get the floor.' => 'a chair the client never mentioned',
        'A 27 kg load, enough for a Persian rug, costs RM 15.50.' => 'a name that isn’t on the fact sheet',
        'We never close on weekends.' => 'it reads as open all night',
        'Buy your detergent before you come, there is none in the shop.' => 'nobody said whether there is any',
        'Wait at the food court across the road and have a hot drink.' => 'what the food court has, the client never said',
        'Get a hot drink at the food court across the road while you wait.' => 'the same',
        'There are chairs in the food court across the road.' => 'the same',
        'Our only member of staff is Sabun, and he doesn’t move.' => 'nobody said whether there is any staff',
        'The staff consists of one cat, and Sabun is not going to help you.' => 'the same',
        'Special delivery: Rambutan' => 'a headline that offers a delivery to anybody in a hurry',
    ];

    public function test_right_sentences_stay_and_wrong_ones_are_found(): void
    {
        config(['desk.with_gaps' => false]);
        $this->seed(DatabaseSeeder::class);
        $sheets = Shop::query()->with(['client', 'washers', 'services'])->get()->keyBy('slug')->map(FactSheet::of(...));
        $checker = $this->app->make(Checker::class);

        $missed = $held = [];
        foreach (file(__DIR__.'/sentences.jsonl', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $row = json_decode($line, true);
            $sheet = $sheets[$row['shop']];
            $copy = PageCopy::fromArray([
                'title' => "Laundry in {$sheet->town}", 'description' => 'A laundry.', 'headline' => 'Laundry', 'intro' => 'Hello.',
                'sections' => [['heading' => 'Washing', 'body' => 'Hello.']],
                'questions' => [['question' => $row['question'] ?? 'Is this a laundry?', 'answer' => 'Yes.']],
            ])->with($row['field'], $row['text']);
            $mistakes = $checker->check(new Proof($copy, $sheet))->mistakes();

            if ($row['wrong'] && $mistakes === [] && ! isset(self::NOT_FOUND[$row['kind']]) && ! isset(self::NOT_FOUND[$row['text']])) {
                $missed[] = "{$row['kind']} [{$row['shop']}] ".(isset($row['question']) ? "{$row['question']} " : '').$row['text'];
            }
            if (! $row['wrong'] && $mistakes !== [] && ! isset(self::HELD_ANYWAY[$row['text']])) {
                $held[] = "{$row['kind']} [{$row['shop']}] {$row['text']} <- {$mistakes[0]->check}: {$mistakes[0]->message}";
            }
        }

        $this->assertSame([], $held, 'right sentences that were held');
        $this->assertSame([], $missed, 'wrong sentences that went through');
    }
}
