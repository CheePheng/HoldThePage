<?php

// What happens to the desk's queries when there are not 48 pages but hundreds of thousands? And how do you add an index to
// that table while people work with it?
//
//   php tests/BigTable/measure.php [pages] [json file]      needs MySQL: DB_HOST, DB_PORT, DB_USERNAME, DB_PASSWORD
//
// The queries are the app's own: they are caught on their way to the database, and MySQL explains what it does for them. The
// number of rows read is the same on every machine; the milliseconds aren't.

use App\Enums\PageStatus;
use App\Models\Page;
use App\Repositories\PageRepository;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Pagination\Cursor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require __DIR__.'/../../vendor/autoload.php';
putenv('DB_DATABASE=big_table');
$_ENV['DB_DATABASE'] = $_SERVER['DB_DATABASE'] = 'big_table';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$app->instance('request', Request::create('/api/pages'));

$pages = (int) ($argv[1] ?? 200_000);
const LIST_INDEX = 'pages_status_status_at_id_index';
$say = fn (string $text) => fwrite(STDERR, $text."\n");

// --- Filling it

$say("Filling the tables: {$pages} pages");
config(['database.connections.mysql.database' => null]);
Schema::dropDatabaseIfExists('big_table');
Schema::createDatabase('big_table');
config(['database.connections.mysql.database' => 'big_table']);
DB::purge('mysql');
$app->make(Kernel::class)->call('migrate:fresh', ['--force' => true]);
DB::statement('set session cte_max_recursion_depth = 10000000');
DB::table('clients')->insert(['id' => 1, 'name' => 'Many shops', 'website' => 'https://wetcat.test']);
DB::table('prompts')->insert(['id' => 1, 'version' => 1, 'label' => 'x', 'body' => 'x']);
$numbers = "with recursive n (i) as (select 1 union all select i + 1 from n where i < {$pages})";
DB::statement("insert into shops (id, client_id, slug, name, town, street, nearby, phone, opens_at, closes_at, wash_minutes, dryers, dryer_minutes, parking_bays, wifi, takes_cards, takes_ewallet, cat_name, cat_coat, created_at, updated_at)
    {$numbers} select i, 1, concat('shop-', i), concat('Wet Cat ', i), concat('Town ', i % 500), '1 Jalan Sabun', 'next to the clinic', '07-555 0100', 360, 1440, 30, 8, 6, 2, 1, 1, 1, 'Sabun', 'a black cat', now(), now() from n");
// Most pages are online, a few wait for a person: 94% live, 2% held, the rest on their way. They changed at 200,000 different moments.
DB::statement("insert into pages (id, shop_id, prompt_id, status, status_at, ticket, drafts_written, score, revision, created_at, updated_at)
    {$numbers} select i, i, 1,
        case when i % 100 < 94 then 'live' when i % 100 < 96 then 'held' when i % 100 = 96 then 'waiting' when i % 100 = 97 then 'writing' when i % 100 = 98 then 'approved' else 'new' end,
        timestampadd(second, (i * 7919) % {$pages}, '2026-01-01'), 4, 1, 100, 1, '2026-01-01', '2026-06-01' from n");
DB::statement("insert into photos (page_id, number, file, made_by, wish, created_at, updated_at)
    {$numbers} select i, 1, concat('shop-', i, '.webp'), 'x', 'x', '2026-01-01', '2026-01-01' from n where i % 100 < 94");
$events = 0;
for ($step = 0; $step < 6; $step++) {
    $events += DB::affectingStatement("insert into page_events (page_id, what, who, ticket, created_at) {$numbers} select i, 'taken', 'w1', {$step}, timestampadd(second, i, '2026-01-01') from n");
}
DB::statement('analyze table pages, page_events, shops, photos');

// --- Asking the app's own questions

$repository = $app->make(PageRepository::class);

/**
 * Asks one of the app's questions, and has MySQL do the queries behind it again with a stopwatch. Often there are several: the
 * pages, their shops, their pictures. All of them count.
 *
 * @return array{sql: string, rowsRead: int, ms: float, plan: string}
 */
$ask = function (Closure $question): array {
    DB::flushQueryLog();
    DB::enableQueryLog();
    $question();
    $caught = DB::getQueryLog();
    DB::disableQueryLog();

    $sql = $plans = [];
    $rowsRead = $ms = 0;
    foreach ($caught as ['query' => $query, 'bindings' => $bindings]) {
        $rows = PHP_INT_MAX;
        for ($i = 0; $i < 3; $i++) { // the first time, MySQL also reads about the table itself
            DB::statement('flush status');
            DB::select($query, $bindings);
            $rows = min($rows, array_sum(array_map(fn (object $line) => (int) $line->Value, DB::select("show session status like 'Handler_read%'"))));
        }
        $times = [];
        for ($i = 0; $i < 7; $i++) {
            $plan = (string) array_first((array) DB::select("explain analyze {$query}", $bindings)[0]);
            preg_match('/actual time=[\d.e+-]+\.\.([\d.e+-]+)/', $plan, $time);
            $times[] = (float) $time[1];
        }
        sort($times);
        $sql[] = $query;
        $plans[] = trim($plan);
        $rowsRead += $rows;
        $ms += $times[3];
    }
    // The ids of 500 shops tell nobody anything.
    $text = fn (array $lines) => (string) preg_replace('/(\(\d+, ?\d+, ?\d+), ?[\d, ]+\)/', '$1, …)', implode("\n", $lines));

    return ['sql' => $text($sql), 'rowsRead' => $rowsRead, 'ms' => round($ms, 2), 'plan' => $text($plans)];
};

$firstScreen = fn () => $repository->inStatus(PageStatus::Live);
$deep = (int) ($pages * 0.9);
/** @var Page $before the last row before the deep screen */
$before = Page::query()->where('status', PageStatus::Live)->orderByDesc('status_at')->orderByDesc('id')->offset($deep - 1)->limit(1)->firstOrFail();
$cursor = new Cursor(['status_at' => $before->status_at->format('Y-m-d H:i:s.v'), 'id' => $before->id]);
$deepScreen = function () use ($repository, $cursor): void {
    request()->merge(['cursor' => $cursor->encode()]);
    $repository->inStatus(PageStatus::Live);
    request()->replace([]);
};
$deepWithOffset = fn () => Page::query()->with(['shop:id,name,town,slug', 'photo:id,page_id,file'])
    ->where('status', PageStatus::Live)->orderByDesc('status_at')->orderByDesc('id')->offset($deep)->limit(51)->get();
$newest = (int) DB::table('page_events')->max('id');

$say('Asking what the wall asks: everything when it opens, and later only what is new');
$wall = [
    'shows' => $repository->changedSince(0)->count(),
    'pages' => $ask(fn () => $repository->changedSince(0)),
    'events' => $ask(fn () => $repository->eventsSince(0)),
    'counts' => $ask(fn () => $repository->counts()),
];
$poll = $ask(fn () => [$repository->eventsSince($newest - 20), $repository->changedSince($newest - 20)]);

$say('Asking for the list of one status, with its index');
$with = $ask($firstScreen);
$deepCursor = $ask($deepScreen);
$deepOffset = $ask($deepWithOffset);

$say('The same without the index');
Schema::table('pages', fn ($table) => $table->dropIndex(LIST_INDEX));
$without = $ask($firstScreen);

// --- Adding the index back while the workers go on writing

/**
 * Another process saves a page every few milliseconds, as the workers do, and writes down how long each one had to wait.
 *
 * @return array{writes: int, longestWaitMs: float, tookMs: int}
 */
$whileWriting = function (string $statement) use ($pages): array {
    $stop = tempnam(sys_get_temp_dir(), 'stop');
    unlink($stop);
    $writer = proc_open([PHP_BINARY, __DIR__.'/writer.php', (string) $pages, $stop], [1 => ['pipe', 'w'], 2 => STDERR], $pipes);
    fgets($pipes[1]); // it is connected and writing
    usleep(500_000);
    $started = hrtime(true);
    DB::statement($statement);
    $took = intdiv(hrtime(true) - $started, 1_000_000);
    usleep(300_000);
    touch($stop);
    $said = json_decode((string) stream_get_contents($pipes[1]), true, flags: JSON_THROW_ON_ERROR);
    proc_close($writer);
    unlink($stop);

    return [...$said, 'tookMs' => $took];
};

$add = 'alter table pages add index '.LIST_INDEX.' (status, status_at, id)';
$say('Adding the index in place, while another process writes');
$online = $whileWriting("{$add}, algorithm=inplace, lock=none");
Schema::table('pages', fn ($table) => $table->dropIndex(LIST_INDEX));
$say('The same by copying the table');
$copying = $whileWriting("{$add}, algorithm=copy, lock=shared");

$result = [
    'database' => 'MySQL '.DB::scalar('select version()'),
    'pages' => $pages,
    'events' => $events,
    'wall' => $wall,
    'poll' => $poll,
    'list' => ['without' => $without, 'with' => $with],
    'deep' => ['screen' => intdiv($deep, 50), 'offset' => $deepOffset, 'cursor' => $deepCursor],
    'index' => ['online' => $online, 'copying' => $copying],
];
$json = json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
if (isset($argv[2])) {
    file_put_contents($argv[2], $json);
}
echo $json;

// The claims the page makes. If one stops being true, this fails.
$isRight = $wall['pages']['rowsRead'] < 3000 && $wall['counts']['ms'] > $wall['pages']['ms'] + $wall['events']['ms']
    && $with['rowsRead'] < 300 && $deepCursor['rowsRead'] < 300 && $without['rowsRead'] >= $pages && $deepOffset['rowsRead'] > $deep
    && $online['longestWaitMs'] < $copying['longestWaitMs'];
exit($isRight ? 0 : 1);
