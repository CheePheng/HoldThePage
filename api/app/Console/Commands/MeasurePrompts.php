<?php

namespace App\Console\Commands;

use App\Checking\Checker;
use App\Checking\Lookalikes;
use App\Checking\Proof;
use App\Checking\Spotted;
use App\Checking\Verdict;
use App\Models\Page;
use App\Models\Prompt;
use App\Writing\FactSheet;
use App\Writing\PageCopy;
use App\Writing\UnreadableAnswer;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

/**
 * Compares the prompts on the same shops: how many first drafts could go online as they are? It reads the recorded answers,
 * so it asks no AI and gives the same result every time.
 */
final class MeasurePrompts extends Command
{
    protected $signature = 'prompts:measure
        {file : The recorded answers (recordings/drafts.json)}
        {--from=1 : The first shop}
        {--to=48 : The last shop}
        {--json= : Also write the result to this file}
        {--show : Print what was found}';

    protected $description = 'Compare the prompts on recorded first drafts';

    /** The managers' lines came onto the fact sheet with this version. Older drafts can't be blamed for leaving them out. */
    private const int LINES_SINCE = 4;

    public function handle(Checker $checker, Lookalikes $lookalikes): int
    {
        /** @var array<string, array{answer: mixed, ms: int, tokensIn: int, tokensOut: int, model: string, at: string}> $recorded */
        $recorded = json_decode((string) file_get_contents($this->argument('file')), true, flags: JSON_THROW_ON_ERROR);
        $pages = Page::query()->with(['shop' => ['client', 'washers', 'services']])
            ->whereBetween('id', [(int) $this->option('from'), (int) $this->option('to')])->orderBy('id')->get();

        $results = [];
        foreach (Prompt::query()->orderBy('version')->get() as $prompt) {
            $pages->load(['shop' => ['client', 'washers', 'services']]);
            $results[] = $this->measure($prompt, $pages, $recorded, $checker, $lookalikes);
        }

        $this->table(['Prompt', 'Drafts', 'Good at once', 'With a mistake', 'Average score', 'Alike (median, highest)', 'Mistakes by check'], array_map(fn (array $row) => [
            "v{$row['version']} {$row['label']}", $row['drafts'], $row['passed'], $row['withMistakes'], $row['averageScore'], "{$row['alike']['median']}%, {$row['alike']['highest']}%",
            implode(', ', array_map(fn (string $check, int $n) => "{$check} {$n}", array_keys($row['mistakes']), $row['mistakes'])),
        ], $results));

        if ($this->option('json')) {
            file_put_contents($this->option('json'), json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)."\n");
        }

        return self::SUCCESS;
    }

    /**
     * @param  Collection<int, Page>  $pages
     * @param  array<string, array{answer: mixed, ms: int, tokensIn: int, tokensOut: int, model: string, at: string}>  $recorded
     * @return array{version: int, label: string, body: string, drafts: int, passed: int, withMistakes: int, averageScore: int, averageSeconds: float, averageTokens: int, mistakes: array<string, int>, alike: array{median: int, highest: int}, pages: list<array{shop: string, score: int, good: bool}>}
     */
    private function measure(Prompt $prompt, Collection $pages, array $recorded, Checker $checker, Lookalikes $lookalikes): array
    {
        // Every prompt starts with a clean table: its pages are only compared with each other.
        $this->laravel->make('db')->table('fingerprints')->delete();
        $this->laravel->make('db')->table('drafts')->delete();

        $scores = $seconds = $tokens = $shingles = $each = [];
        $passed = $withMistakes = 0;
        $mistakes = [];
        foreach ($pages as $page) {
            $kept = $recorded["{$page->shop->slug}/v{$prompt->version}/1"] ?? null;
            if ($kept === null) {
                continue;
            }
            $seconds[] = $kept['ms'] / 1000;
            $tokens[] = $kept['tokensIn'] + $kept['tokensOut'];
            $copy = $this->read($kept['answer']);
            if ($prompt->version < self::LINES_SINCE) {
                $page->shop->anything_else = null;
            }
            $verdict = $copy === null ? null : $this->check($page, $copy, $checker, $lookalikes);
            if ($copy !== null) {
                $shingles[] = $lookalikes->shingles(new Proof($copy, FactSheet::of($page->shop)));
            }
            $scores[] = $verdict->score ?? 0;
            $passed += $verdict?->passes() ? 1 : 0;
            $each[] = ['shop' => $page->shop->slug, 'score' => $verdict->score ?? 0, 'good' => $verdict?->passes() ?? false];
            $withMistakes += $verdict === null || $verdict->mistakes() !== [] ? 1 : 0;
            foreach ($verdict?->mistakes() ?? [] as $mistake) {
                $mistakes[$mistake->check] = ($mistakes[$mistake->check] ?? 0) + 1;
            }
            if ($this->option('show')) {
                $this->line("v{$prompt->version} {$page->shop->slug}: ".($verdict === null ? 'no page' : $verdict->score.' '.implode(' | ', array_map(
                    fn (Spotted $spot) => ($spot->points >= 30 ? 'MISTAKE ' : '').$spot->message, $verdict->spotted))));
            }
        }
        arsort($mistakes);
        $drafts = count($scores);
        $average = fn (array $numbers): float => $numbers === [] ? 0.0 : array_sum($numbers) / count($numbers);

        return [
            'version' => $prompt->version, 'label' => $prompt->label, 'body' => $prompt->body, 'drafts' => $drafts, 'passed' => $passed, 'withMistakes' => $withMistakes,
            'averageScore' => (int) round($average($scores)), 'averageSeconds' => round($average($seconds), 1),
            'averageTokens' => (int) round($average($tokens)), 'mistakes' => $mistakes, 'alike' => self::alike($shingles), 'pages' => $each,
        ];
    }

    /**
     * How much of a page is word for word on the page most like it, with the shops' own facts left out.
     *
     * @param  list<array<int, true>>  $pages
     * @return array{median: int, highest: int} in percent
     */
    private static function alike(array $pages): array
    {
        $closest = [];
        foreach ($pages as $i => $page) {
            $others = $pages;
            unset($others[$i]);
            $closest[] = (int) round(100 * max(0, ...array_map(fn (array $other) => Lookalikes::alike($page, $other), $others)));
        }
        sort($closest);

        return ['median' => $closest[intdiv(count($closest), 2)] ?? 0, 'highest' => $closest[count($closest) - 1] ?? 0];
    }

    private function read(mixed $answer): ?PageCopy
    {
        try {
            return is_array($answer) ? PageCopy::fromArray($answer) : PageCopy::fromAnswer((string) $answer);
        } catch (UnreadableAnswer) {
            return null;
        }
    }

    private function check(Page $page, PageCopy $copy, Checker $checker, Lookalikes $lookalikes): Verdict
    {
        $proof = new Proof($copy, FactSheet::of($page->shop), $page->id);
        $verdict = $checker->check($proof);
        $page->drafts()->create(['number' => 1, 'written_by' => 'recorded', 'copy' => $copy->jsonSerialize()]);
        $lookalikes->remember($proof);

        return $verdict;
    }
}
