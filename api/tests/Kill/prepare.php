<?php

// Makes an empty database for the kill test and fills it: php tests/Kill/prepare.php <pages>

use Database\Seeders\PromptSeeder;
use Database\Seeders\ShopSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$connection = config('database.default');
if (config("database.connections.{$connection}.driver") === 'mysql') {
    $name = config("database.connections.{$connection}.database");
    config(["database.connections.{$connection}.database" => null]);
    Schema::connection($connection)->dropDatabaseIfExists($name);
    Schema::connection($connection)->createDatabase($name);
    config(["database.connections.{$connection}.database" => $name]);
    DB::purge($connection);
}
$app->make(Kernel::class)->call('migrate:fresh', ['--force' => true]);
$app->make(Kernel::class)->call('cache:clear');
$app->make(PromptSeeder::class)->run();
DB::transaction(fn () => $app->make(ShopSeeder::class)->run((int) $argv[1]));
