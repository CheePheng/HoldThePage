<?php

// Counts what the kill test left in the database. Prints JSON.

use App\Models\Draft;
use App\Models\Page;
use App\Models\PageEvent;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$events = PageEvent::query()->toBase()->selectRaw('what, count(*) as n')->groupBy('what')->pluck('n', 'what')->map(fn ($n) => (int) $n);
$driver = DB::connection()->getDriverName();

echo json_encode([
    'database' => $driver === 'mysql' ? 'MySQL '.DB::scalar('select version()') : $driver,
    'queue' => config('queue.default') === 'redis' ? 'Redis '.Redis::connection()->info('server')['redis_version'] : 'the same database',
    'live' => Page::query()->where('status', 'live')->count(),
    'states' => Page::query()->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n),
    'drafts' => Draft::query()->count(),
    // Every page of this test is right at the first try, so a second draft means that two workers wrote the same page.
    'pagesWithTwoFirstDrafts' => Page::query()->where('drafts_written', '>', 1)->count(),
    // One ticket may hand in one piece of work.
    'ticketsUsedTwice' => PageEvent::query()->toBase()->select('page_id', 'ticket')->whereIn('what', ['written', 'passed', 'sent-back', 'drawn', 'published'])
        ->groupBy('page_id', 'ticket')->havingRaw('count(*) > 1')->get()->count(),
    'takenOver' => $events['taken-over'] ?? 0,
    'refused' => $events['refused'] ?? 0,
    'rescued' => $events['rescued'] ?? 0,
    'failedJobs' => DB::table('failed_jobs')->count(),
]);
