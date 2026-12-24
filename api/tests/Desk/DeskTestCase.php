<?php

namespace Tests\Desk;

use App\Desk\Desk;
use App\Models\Page;
use Database\Seeders\PromptSeeder;
use Database\Seeders\ShopSeeder;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\Support\World;
use Tests\TestCase;

abstract class DeskTestCase extends TestCase
{
    use RefreshDatabase;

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

    /** Runs a real queue worker until there is nothing it may do right now. */
    protected function work(int $jobs = 0): void
    {
        Artisan::call('queue:work', ['--stop-when-empty' => true, '--queue' => 'publishing,drawing,checking,rewriting,writing', '--max-jobs' => $jobs, '--sleep' => 0]);
    }

    protected function desk(string $worker): Desk
    {
        return new Desk($this->app->make('db')->connection(), $this->app->make(Dispatcher::class), $worker);
    }

    /** @return list<string> */
    protected function history(int $page = 1): array
    {
        return array_values($this->page($page)->events()->pluck('what')->all());
    }
}
