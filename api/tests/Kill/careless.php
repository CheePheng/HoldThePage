<?php

// `artisan`, but with a desk that takes in whatever work arrives, whoever has the page by now. For the kill test's control run.

use App\Desk\Desk;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Foundation\Application;
use Symfony\Component\Console\Input\ArgvInput;
use Tests\Kill\CarelessDesk;

require __DIR__.'/../../vendor/autoload.php';
/** @var Application $app */
$app = require __DIR__.'/../../bootstrap/app.php';
$app->booted(fn () => $app->singleton(Desk::class, fn () => new CarelessDesk(
    $app->make(ConnectionInterface::class), $app->make(Dispatcher::class), (string) getenv('WORKER_NAME'), 100, (int) getenv('QUEUE_RETRY_AFTER') - 2,
)));

exit($app->handleCommand(new ArgvInput));
