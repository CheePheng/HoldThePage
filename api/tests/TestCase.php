<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // The database takes back what a test did. Redis doesn't.
        if (config('cache.default') === 'redis') {
            Cache::flush();
        }
        if (config('queue.default') === 'redis') {
            Redis::connection()->flushdb();
        }
    }
}
