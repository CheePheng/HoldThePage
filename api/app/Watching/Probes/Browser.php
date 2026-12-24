<?php

namespace App\Watching\Probes;

use App\Watching\Look;
use App\Watching\Probe;
use App\Watching\Site;
use Illuminate\Process\Factory;
use Throwable;

/** Opens the site in a real browser without a window, as a visitor would (scripts/look.mjs). */
final readonly class Browser implements Probe
{
    /** Google calls a page slow when its largest part takes longer than this to show up. */
    private const int SLOW = 2500;

    public function __construct(private Factory $process, private string $node = 'node') {}

    public function look(Site $site): Look
    {
        try {
            $result = $this->process->timeout(90)->run([$this->node, base_path('../scripts/look.mjs'), $site->url, $site->shows]);
            /** @var array{status: int, shows: bool, title: string, largestMs: int|null, kilobytes: int, errors: list<string>, missing: list<string>} $seen */
            $seen = json_decode($result->throw()->output(), true, flags: JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            return new Look(problem: "The browser couldn’t open {$site->url}: ".strtok($e->getMessage(), "\n"));
        }
        $facts = ['status' => $seen['status'], 'title' => $seen['title'], 'largestMs' => $seen['largestMs'], 'kilobytes' => $seen['kilobytes']];

        return match (true) {
            $seen['status'] >= 400 => new Look($facts, problem: "The page answers with error {$seen['status']}."),
            ! $seen['shows'] => new Look($facts, problem: "“{$site->shows}” isn’t on the page."),
            $seen['missing'] !== [] => new Look($facts, warning: count($seen['missing'])." files didn’t load, such as {$seen['missing'][0]}."),
            $seen['errors'] !== [] => new Look($facts, warning: "The page reports an error: {$seen['errors'][0]}"),
            ($seen['largestMs'] ?? 0) > self::SLOW => new Look($facts, warning: 'It took '.round($seen['largestMs'] / 1000, 1).' seconds until the page showed up.'),
            default => new Look($facts),
        };
    }
}
