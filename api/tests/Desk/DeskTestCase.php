<?php

namespace Tests\Desk;

use App\Desk\Desk;
use App\Models\Page;
use Closure;
use Database\Seeders\PromptSeeder;
use Database\Seeders\ShopSeeder;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Queue\Queue;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\World;
use Tests\TestCase;

abstract class DeskTestCase extends TestCase
{
    use RefreshDatabase;

    /** In the order in which workers look at them. */
    protected const array QUEUES = ['publishing', 'drawing', 'checking', 'rewriting', 'writing'];

    protected World $world;

    protected function setUp(): void
    {
        parent::setUp();
        $this->world = World::start();
        // The test AI writes the same page for every shop. CopiesTest looks at that; here it would only be in the way.
        config(['desk.alike_limit' => 2.0]);
    }

    protected function shops(int $count = 1): void
    {
        $this->seed(PromptSeeder::class);
        (new ShopSeeder)->run($count);
    }

    protected function page(int $id = 1): Page
    {
        return Page::query()->findOrFail($id);
    }

    /**
     * Runs a real queue worker until there is nothing it may do right now.
     *
     * @param  list<string>  $queues
     */
    protected function work(int $jobs = 0, array $queues = self::QUEUES): void
    {
        Artisan::call('queue:work', ['--stop-when-empty' => true, '--queue' => implode(',', $queues), '--max-jobs' => $jobs, '--sleep' => 0]);
    }

    /**
     * Lets something else happen in the middle of what the test does next, as when another worker or request is quicker.
     *
     * @param  string  $query  a pattern: right after the first query like this
     */
    protected function rightAfter(string $query, Closure $do): void
    {
        $isDone = false;
        DB::listen(function (QueryExecuted $asked) use ($query, $do, &$isDone): void {
            if (! $isDone && preg_match($query, $asked->sql) === 1) {
                $isDone = true;
                $do();
            }
        });
    }

    /** Jobs in the queue, whether it is in the database or in Redis: waiting, delayed or taken by a worker. */
    protected function jobs(): int
    {
        return array_sum(array_map($this->app->make(Queue::class)->size(...), self::QUEUES));
    }

    /** Without patience it takes a page from another worker at once, as if that one's time were up. */
    protected function desk(string $worker, int $patience = 0, int $deaths = 4): Desk
    {
        return new Desk($this->app->make('db')->connection(), $this->app->make(Dispatcher::class), $worker, $deaths, $patience);
    }

    /** @return list<string> */
    protected function history(int $page = 1): array
    {
        return array_values($this->page($page)->events()->pluck('what')->all());
    }
}
