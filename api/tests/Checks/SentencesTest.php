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
    ];

    /** True, but held on purpose: what isn't on the fact sheet doesn't belong on the page. */
    private const array HELD_ANYWAY = [
        'If you start a wash by 11 pm, you are done before midnight.' => 'a time the client never gave',
        'Ribut takes the chair and you get the floor.' => 'a chair the client never mentioned',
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
