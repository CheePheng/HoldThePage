<?php

namespace App\Support;

use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;

/** Laravel's HTTP client, for PHP inside a browser: every request goes through the page around it. */
final class BrowserHttp extends Factory
{
    protected function newPendingRequest(): PendingRequest
    {
        return parent::newPendingRequest()->setHandler(new BrowserTransport);
    }
}
