<?php

namespace App\Console\Commands;

use App\Desk\Desk;
use App\Repositories\PageRepository;
use Illuminate\Console\Command;

/** A worker can die after saving a page and before sending its next job. Such a page would wait forever, so this looks for them. */
final class RescuePages extends Command
{
    protected $signature = 'pages:rescue';

    protected $description = 'Send a new job for every page that lost its own';

    public function handle(PageRepository $pages, Desk $desk): int
    {
        $lost = $pages->withoutJob(now()->subSeconds(config('desk.rescue_after')));
        foreach ($lost as $page) {
            $page->note('rescued', null, ['waiting_since' => $page->status_at->toIso8601String()]);
            $desk->sendOn($page);
        }
        $this->info("{$lost->count()} pages rescued.");

        return self::SUCCESS;
    }
}
