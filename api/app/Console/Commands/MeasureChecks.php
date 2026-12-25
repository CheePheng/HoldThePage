<?php

namespace App\Console\Commands;

use App\Checking\Checker;
use App\Checking\HiddenMistakes;
use App\Checking\Proof;
use App\Models\Page;
use App\Models\Prompt;
use App\Writing\FactSheet;
use App\Writing\PageCopy;
use Illuminate\Console\Command;

/**
 * How many mistakes do the checks find? An AI hid three in every page, and each is tried by itself. When a round has shown us
 * what a check misses, only a new round can say whether it got better.
 */
final class MeasureChecks extends Command
{
    protected $signature = 'checks:measure
        {file : The recorded answers (recordings/drafts.json), with rounds.json beside it}
        {--round= : The set of hidden mistakes, the newest recorded one unless given}
        {--ask : Ask the AI for mistakes where none are recorded}
        {--from=1 : The first shop}
        {--to=48 : The last shop}
        {--json= : Also write the result to this file}';

    protected $description = 'Hide mistakes in finished pages and count how many the checks find';

    /** @var array<string, array{answer: array<string, mixed>|string}> */
    private array $recorded;

    /**
     * What we know about each round. Some of the AI's "mistakes" aren't any: all of them were read, and this says which, and why.
     *
     * @var array<int, array{atFirst?: array{on: string, commit: string, found: int, hidden: int}, noMistakes?: array<string, string>}>
     */
    private array $notes;

    public function handle(Checker $checker, HiddenMistakes $hidden): int
    {
        $file = $this->argument('file');
        $this->recorded = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $this->notes = json_decode((string) @file_get_contents(dirname($file).'/rounds.json'), true) ?? [];
        $newest = max([1, ...array_map(fn (string $key) => preg_match('#/wrong/(\d+)$#', $key, $match) === 1 ? (int) $match[1] : 1, array_keys($this->recorded))]);
        $round = (int) ($this->option('round') ?? $newest);

        $result = $this->measure($round, $checker, $this->option('ask') ? $hidden : null);
        $result['earlier'] = [];
        for ($earlier = 1; $earlier < $round; $earlier++) {
            $atFirst = $this->notes[$earlier]['atFirst'] ?? null;
            if ($atFirst !== null) {
                $result['earlier'][] = ['round' => $earlier, ...$atFirst, 'foundNow' => $this->measure($earlier, $checker)['found']];
            }
        }

        if ($this->option('json')) {
            file_put_contents($this->option('json'), json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)."\n");
        }

        return self::SUCCESS;
    }

    /** @return array{round: int, pages: int, hidden: int, found: int, unusable: int, noMistakes: int, missed: list<array<string, mixed>>} */
    private function measure(int $round, Checker $checker, ?HiddenMistakes $ask = null): array
    {
        $version = (int) Prompt::query()->max('version');
        $result = ['round' => $round, 'pages' => 0, 'hidden' => 0, 'found' => 0, 'unusable' => 0, 'noMistakes' => 0, 'missed' => []];
        foreach (Page::query()->with(['shop' => ['client', 'washers', 'services']])->whereBetween('id', [(int) $this->option('from'), (int) $this->option('to')])->orderBy('id')->get() as $page) {
            $key = "{$page->shop->slug}/v{$version}/1";
            if (! isset($this->recorded[$key])) {
                continue;
            }
            $sheet = FactSheet::of($page->shop);
            $answer = $this->recorded[$key]['answer'];
            $copy = is_array($answer) ? PageCopy::fromArray($answer) : PageCopy::fromAnswer($answer);
            if ($checker->check(new Proof($copy, $sheet, $page->id))->mistakes() !== []) {
                continue; // it has to be right before we make it wrong
            }
            $rounds = array_map(fn (int $number) => "{$key}/wrong".($number === 1 ? '' : "/{$number}"), range(1, $round));
            $read = fn (string $about) => HiddenMistakes::read($this->recorded[$about]['answer'] ?? null);
            $about = array_pop($rounds);
            $mistakes = $ask === null || isset($this->recorded[$about]) ? $read($about) : $ask->ask($about, $sheet, $copy, array_merge(...array_map($read, $rounds)));
            $result['pages'] += $mistakes === [] ? 0 : 1;
            foreach ($mistakes as $number => $mistake) {
                $wrong = HiddenMistakes::hide($copy, $mistake);
                if ($wrong === null) {
                    $result['unusable']++;
                } elseif (isset($this->notes[$round]['noMistakes']["{$page->shop->slug}/{$number}"])) {
                    $result['noMistakes']++;
                } else {
                    $result['hidden']++;
                    $found = $checker->check(new Proof($wrong, $sheet, $page->id))->mistakes();
                    $this->line(($found === [] ? 'MISSED ' : 'found  ')."{$page->shop->slug}/{$number} {$mistake['before']}  =>  {$mistake['after']}  ({$mistake['what']})", verbosity: 'v');
                    if ($found !== []) {
                        $result['found']++;
                    } else {
                        $result['missed'][] = ['shop' => $page->shop->slug, 'number' => $number, ...$mistake];
                    }
                }
            }
        }
        $this->info("Round {$round}: {$result['found']} of {$result['hidden']} hidden mistakes found on {$result['pages']} pages. {$result['noMistakes']} were none, {$result['unusable']} couldn’t be used.");

        return $result;
    }
}
