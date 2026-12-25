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
        {file : The recorded answers (recordings/drafts.json)}
        {--round= : The set of hidden mistakes, the newest recorded one unless given}
        {--ask : Ask the AI for mistakes where none are recorded}
        {--from=1 : The first shop}
        {--to=48 : The last shop}
        {--json= : Also write the result to this file}';

    protected $description = 'Hide mistakes in finished pages and count how many the checks find';

    public function handle(Checker $checker, HiddenMistakes $hidden): int
    {
        /** @var array<string, array{answer: array<string, mixed>|string}> $recorded */
        $recorded = json_decode((string) file_get_contents($this->argument('file')), true, flags: JSON_THROW_ON_ERROR);
        $round = (int) ($this->option('round') ?? max([1, ...array_map(fn (string $key) => preg_match('#/wrong/(\d+)$#', $key, $match) === 1 ? (int) $match[1] : 1, array_keys($recorded))]));
        // Some of the AI's "mistakes" aren't any. All of them were read, and this file says which, and why.
        $noMistakes = json_decode((string) @file_get_contents(dirname($this->argument('file')).'/no-mistakes.json'), true)[$round] ?? [];
        $version = (int) Prompt::query()->max('version');

        $result = ['round' => $round, 'pages' => 0, 'hidden' => 0, 'found' => 0, 'unusable' => 0, 'noMistakes' => 0, 'missed' => []];
        foreach (Page::query()->with(['shop' => ['client', 'washers', 'services']])->whereBetween('id', [(int) $this->option('from'), (int) $this->option('to')])->orderBy('id')->get() as $page) {
            $key = "{$page->shop->slug}/v{$version}/1";
            if (! isset($recorded[$key])) {
                continue;
            }
            $sheet = FactSheet::of($page->shop);
            $copy = is_array($recorded[$key]['answer']) ? PageCopy::fromArray($recorded[$key]['answer']) : PageCopy::fromAnswer($recorded[$key]['answer']);
            if ($checker->check(new Proof($copy, $sheet, $page->id))->mistakes() !== []) {
                continue; // it has to be right before we make it wrong
            }
            $rounds = array_map(fn (int $number) => "{$key}/wrong".($number === 1 ? '' : "/{$number}"), range(1, $round));
            $read = fn (string $about) => HiddenMistakes::read($recorded[$about]['answer'] ?? null);
            $about = array_pop($rounds);
            $mistakes = match (true) {
                isset($recorded[$about]) => $read($about),
                (bool) $this->option('ask') => $hidden->ask($about, $sheet, $copy, array_merge(...array_map($read, $rounds))),
                default => [],
            };
            $result['pages'] += $mistakes === [] ? 0 : 1;
            foreach ($mistakes as $number => $mistake) {
                $wrong = HiddenMistakes::hide($copy, $mistake);
                if ($wrong === null) {
                    $result['unusable']++;
                } elseif (isset($noMistakes["{$page->shop->slug}/{$number}"])) {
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
        if ($this->option('json')) {
            file_put_contents($this->option('json'), json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)."\n");
        }

        return self::SUCCESS;
    }
}
