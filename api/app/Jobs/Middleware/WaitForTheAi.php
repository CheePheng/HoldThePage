<?php

namespace App\Jobs\Middleware;

use App\Ai\AiService;
use App\Ai\AiUnavailable;
use App\Jobs\DrawPicture;
use App\Jobs\WriteDraft;
use App\Support\Breaker;
use Closure;

/** Sends a job back to the queue for a while when the AI doesn't answer, instead of failing it. */
final readonly class WaitForTheAi
{
    public function __construct(private Breaker $breaker, private AiService $ai) {}

    /** @param Closure(WriteDraft|DrawPicture): void $next */
    public function handle(WriteDraft|DrawPicture $job, Closure $next): void
    {
        $breaker = $this->breaker->of($job instanceof DrawPicture ? 'pictures' : 'texts');
        $wait = $breaker->wait();
        if ($wait > 0) {
            $job->release($wait + mt_rand(0, 2));

            return;
        }

        $this->ai->answered = null;
        $retryAfter = null;
        try {
            $next($job);
        } catch (AiUnavailable $e) {
            $retryAfter = $e->retryAfter;
            $job->release(max($retryAfter ?? 0, $this->delay($job->attempts())));
        } finally {
            // Not how the job ended, but how its last request did: some jobs find out that they have nothing to ask.
            match ($this->ai->answered) {
                true => $breaker->answered(),
                false => $breaker->failed($retryAfter),
                null => $breaker->notAsked(),
            };
        }
    }

    /** At most 2, 4, 8 … 60 seconds, and by chance less, so that the workers don't all come back at the same moment. */
    private function delay(int $attempt): int
    {
        return mt_rand(1, min(60, 2 ** min(6, max(1, $attempt))));
    }
}
