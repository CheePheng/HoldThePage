<?php

namespace App\Jobs\Middleware;

use App\Desk\Overtaken;
use App\Jobs\CheckDraft;
use App\Jobs\DrawPicture;
use App\Jobs\PublishPage;
use App\Jobs\WriteDraft;
use Closure;

/**
 * A worker that was overtaken puts the job back instead of finishing it.
 *
 * Laravel deletes a job when its worker is done, and in a database queue that is the same row which the next worker is
 * working on by now. If that one dies, no one would ever come back to the page. The kill test lost 2 of 1,000 pages like this.
 */
final readonly class KeepTheJob
{
    /** @param int $after seconds until the queue gives a job to the next worker */
    public function __construct(private int $after) {}

    /** @param Closure(WriteDraft|CheckDraft|DrawPicture|PublishPage): void $next */
    public function handle(WriteDraft|CheckDraft|DrawPicture|PublishPage $job, Closure $next): void
    {
        try {
            $next($job);
        } catch (Overtaken) {
            $job->release($this->after);
        }
    }
}
