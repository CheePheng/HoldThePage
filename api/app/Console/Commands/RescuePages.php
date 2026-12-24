<?php

namespace App\Console\Commands;

use App\Desk\Desk;
use App\Enums\PageStatus;
use App\Repositories\PageRepository;
use Illuminate\Console\Command;
use Illuminate\Contracts\Queue\Queue;

/** A worker can die after saving a page and before sending its next job, and a queue can lose a job. Such pages would wait forever, so this looks for them. */
final class RescuePages extends Command
{
    protected $signature = 'pages:rescue';

    protected $description = 'Send a new job for every page that lost its own';

    public function handle(PageRepository $pages, Desk $desk, Queue $queue): int
    {
        // A page may wait for hours when many others go first. Its job is only lost when there is none left it could be.
        $jobs = fn (PageStatus $status) => array_sum(array_map($queue->size(...), $status->queues()));
        $lost = $pages->lost(
            unsentSince: now()->subSeconds(config('desk.rescue_after')),
            // By then the queue has given the job to a second worker, and that one has had its time, too.
            unfinishedSince: now()->subSeconds(2 * self::retryAfter()),
            withoutJobs: array_filter(PageStatus::cases(), fn (PageStatus $status) => $status->needsWorker() && $jobs($status) === 0),
        );
        foreach ($lost as $page) {
            $page->note('rescued', null, ['waiting_since' => $page->status_at->toIso8601String()]);
            $desk->sendOn($page);
        }
        $this->info("{$lost->count()} pages rescued.");

        return self::SUCCESS;
    }

    private static function retryAfter(): int
    {
        return (int) config('queue.connections.'.config('queue.default').'.retry_after');
    }
}
