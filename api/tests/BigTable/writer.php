<?php

// Plays the workers while the index is being added: saves one page after another until it is told to stop, and then says how
// long the slowest one took. Used by measure.php.

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$_ENV['DB_DATABASE'] = $_SERVER['DB_DATABASE'] = 'big_table';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$pages = (int) $argv[1];
DB::connection()->getPdo();
echo "writing\n";
flush();

$stop = $argv[2]; // it stops as soon as this file exists
$writes = 0;
$longest = 0.0;
$until = hrtime(true) + 120 * 1_000_000_000;
while (hrtime(true) < $until && ! file_exists($stop)) {
    $id = ($writes * 7919) % $pages + 1;
    $started = hrtime(true);
    DB::update('update pages set status_at = now(3), ticket = ticket + 1, updated_at = now(3) where id = ?', [$id]);
    $longest = max($longest, (hrtime(true) - $started) / 1_000_000);
    $writes++;
    usleep(2000);
}

echo json_encode(['writes' => $writes, 'longestWaitMs' => round($longest, 1)]);
