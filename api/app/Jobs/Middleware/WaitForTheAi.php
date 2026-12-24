<?php

namespace App\Jobs\Middleware;

use App\Desk\AiBreaker;
use App\Jobs\WriteDraft;
use App\Writing\AiUnavailable;
use Closure;

/** Sends a job back to the queue for a while when the AI doesn't answer, instead of failing it. */
final readonly class WaitForTheAi
{
    public function __construct(private AiBreaker $breaker) {}

    /** @param Closure(WriteDraft): void $next */
    public function handle(WriteDraft $job, Closure $next): void
    {
        $wait = $this->breaker->wait();
        if ($wait > 0) {
            $job->release($wait + random_int(0, 2));

            return;
        }

        try {
            $next($job);
            $this->breaker->answered();
        } catch (AiUnavailable $e) {
            $this->breaker->failed($e->retryAfter);
            $job->release(max($e->retryAfter ?? 0, $this->delay($job->attempts())));
        }
    }

    /** At most 2, 4, 8 … 60 seconds, and by chance less, so that the workers don't all come back at the same moment. */
    private function delay(int $attempt): int
    {
        return random_int(1, min(60, 2 ** min(6, max(1, $attempt))));
    }
}
