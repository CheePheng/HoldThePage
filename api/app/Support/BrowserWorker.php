<?php

namespace App\Support;

use Illuminate\Queue\Worker;

/**
 * Laravel's queue worker, for PHP inside a browser. Only the waiting differs: instead of sleeping, it asks the page to wake
 * it, so an idle worker costs nothing.
 */
final class BrowserWorker extends Worker
{
    /** @param int|float $seconds */
    public function sleep($seconds): void
    {
        PageAround::ask(['type' => 'idle', 'seconds' => $seconds]);
    }
}
