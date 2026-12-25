<?php

namespace Tests\Desk;

use App\Ai\AiBreaker;
use App\Checking\Check;
use App\Checking\Checker;
use App\Checking\Checks\Copies;
use App\Checking\Proof;
use App\Desk\Desk;
use App\Enums\PageStatus;
use App\Jobs\CheckDraft;
use App\Jobs\DrawPicture;
use App\Jobs\PublishPage;
use App\Jobs\WriteDraft;
use App\Publishing\HttpPress;
use App\Repositories\PageRepository;
use Closure;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\World;
use TypeError;

final class PipelineTest extends DeskTestCase
{
    public function test_a_good_page_goes_online_by_itself(): void
    {
        $this->shops();
        $this->desk('boss')->start(1);

        $this->work();

        $page = $this->page();
        $this->assertSame(PageStatus::Live, $page->status, (string) $page->held_because);
        $this->assertSame([1, 1, 100], [$page->revision, $page->drafts_written, $page->score]);
        $this->assertSame(['johor-bahru-r1'], $this->world->orders);
        $this->assertSame(['queued', 'taken', 'written', 'taken', 'passed', 'taken', 'drawn', 'taken', 'published'], $this->history());
        $this->assertSame(0, $this->jobs());
    }

    public function test_a_mistake_goes_back_to_the_ai_with_what_was_wrong(): void
    {
        $this->shops();
        $this->world->answers = [fn (array $page) => ['headline' => 'Open since 1998'] + $page];
        $this->desk('boss')->start(1);

        $this->work();

        $this->assertSame(PageStatus::Live, $this->page()->status);
        $this->assertSame(2, $this->page()->drafts_written);
        $this->assertContains('sent-back', $this->history());
        $second = $this->world->asked[1]['messages'];
        $this->assertSame('assistant', $second[2]['role']);
        $this->assertStringContainsString('The number 1998 isn’t on the fact sheet.', $second[3]['content']);
    }

    public function test_after_three_bad_drafts_a_person_has_to_look(): void
    {
        $this->shops();
        $bad = fn (array $page) => ['headline' => 'The cheapest laundry'] + $page;
        $this->world->answers = [$bad, $bad, $bad];
        $this->desk('boss')->start(1);

        $this->work();

        $page = $this->page();
        $this->assertSame(PageStatus::Held, $page->status);
        $this->assertSame('“The cheapest” is a promise nobody can prove.', $page->held_because);
        $this->assertCount(3, $this->world->asked);
        $this->assertSame([], $this->world->orders);
    }

    public function test_an_answer_that_is_no_page_counts_as_a_bad_draft(): void
    {
        $this->shops();
        $nonsense = fn () => ['title' => 'Only a title'];
        $this->world->answers = [$nonsense, $nonsense, $nonsense];
        $this->desk('boss')->start(1);

        $this->work();

        $this->assertSame(PageStatus::Held, $this->page()->status);
        $this->assertSame('The AI didn’t send a usable page', $this->page()->held_because);
    }

    public function test_the_ai_is_left_alone_when_it_is_down_and_no_page_is_lost(): void
    {
        $this->shops(6);
        $this->world->answers = array_fill(0, 3, World::down());
        $this->desk('boss')->start(1, 2, 3, 4, 5, 6);

        $this->work();
        // Three failures, then every worker stops asking.
        $this->assertCount(3, $this->world->asked);
        $this->assertSame(['waiting' => 6], $this->counts());

        // The pause is over: one page tries first, and the rest follow once it got through.
        $this->travel(30)->seconds();
        $this->work();
        $this->travel(90)->seconds();
        $this->work();
        $this->assertSame(['live' => 6], $this->counts());
        $this->assertCount(9, $this->world->asked);
    }

    public function test_it_waits_as_long_as_the_ai_asks_for(): void
    {
        $this->shops();
        $this->world->answers = [World::busy(40)];
        $this->desk('boss')->start(1);

        $this->work();
        $this->travel(30)->seconds();
        $this->work();
        $this->assertCount(1, $this->world->asked);

        $this->travel(15)->seconds();
        $this->work();
        $this->assertSame(PageStatus::Live, $this->page()->status);
    }

    public function test_the_pause_grows_but_never_past_its_limit(): void
    {
        $breaker = new AiBreaker(Cache::store('array'), limit: 3, pause: 10, longestPause: 25);
        $pauses = [];
        for ($failure = 1; $failure <= 6; $failure++) {
            $breaker->failed();
            $pauses[] = $breaker->wait();
        }

        $this->assertSame([0, 0, 10, 20, 25, 25], $pauses);
        $breaker->answered();
        $this->assertSame(0, $breaker->wait());
    }

    public function test_a_timeout_is_tried_again(): void
    {
        $this->shops();
        $this->world->answers = [World::silent()];
        $this->desk('boss')->start(1);

        $this->work();
        $this->assertSame(PageStatus::Waiting, $this->page()->status);
        $this->travel(5)->seconds();
        $this->work();

        $this->assertSame(PageStatus::Live, $this->page()->status);
        $this->assertContains('put-back', $this->history());
    }

    public function test_a_page_that_stops_every_worker_is_held(): void
    {
        $this->shops();
        $this->desk('boss')->start(1);
        foreach (['one', 'two', 'three', 'four'] as $worker) {
            $this->assertNotNull($this->desk($worker)->take(1, PageStatus::Writing)); // and then it dies
        }

        $this->work();

        $this->assertSame(PageStatus::Held, $this->page()->status);
        $this->assertSame('4 workers stopped in the middle of this page', $this->page()->held_because);
        $this->assertSame([], $this->world->asked);
    }

    public function test_a_job_that_doesnt_ask_the_ai_says_nothing_about_it(): void
    {
        $this->shops(2);
        $this->page()->shop()->firstOrFail()->washers()->where('kg', 18)->update(['price_sen' => null]);
        $breaker = $this->app->make(AiBreaker::class);
        foreach (range(1, 3) as $_) {
            $breaker->failed();
        }
        $this->travel(11)->seconds(); // the pause is over, and the first one may try

        $this->desk('boss')->start(1);
        $this->work();
        $this->assertSame([PageStatus::Held, 0], [$this->page()->status, count($this->world->asked)]);
        $this->assertNotNull($breaker->pausedUntil(), 'The AI hasn’t answered anybody yet.');

        $this->desk('boss')->start(2);
        $this->work();
        $this->assertSame(PageStatus::Live, $this->page(2)->status, 'The next one may try right away.');
        $this->assertNull($breaker->pausedUntil());
    }

    public function test_a_refusal_is_an_answer_too(): void
    {
        $this->shops();
        $breaker = $this->app->make(AiBreaker::class);
        foreach (range(1, 3) as $_) {
            $breaker->failed();
        }
        $this->travel(11)->seconds();
        $this->world->answers = [fn () => Http::response('Wrong key', 401)];
        $this->desk('boss')->start(1);
        $this->work(jobs: 1);

        $this->assertCount(1, $this->world->asked);
        $this->assertNull($breaker->pausedUntil());
    }

    public function test_a_refusal_says_why(): void
    {
        $this->shops();
        $this->world->answers = array_fill(0, 3, fn () => Http::response(['error' => ['message' => 'There is no such model']], 404));
        $this->desk('boss')->start(1);
        for ($try = 0; $try < 3; $try++) {
            $this->work();
            $this->travel(15)->seconds();
        }

        $this->assertSame([PageStatus::Held, 'The AI refused the request (error 404): There is no such model'], [$this->page()->status, $this->page()->held_because]);
    }

    /** The painter works, but the one that looks at its pictures doesn't: every try would cost another picture. */
    public function test_half_an_ai_that_is_down_stops_the_workers_too(): void
    {
        $this->shops(4);
        $this->world->seen = array_fill(0, 50, World::down());
        $this->desk('boss')->start(1, 2, 3, 4);
        $this->work(queues: ['checking', 'writing']);
        $this->assertSame(['approved' => 4], $this->counts());
        $this->work();

        $this->assertCount(3, $this->world->wishes);
        $this->assertNotNull($this->app->make(AiBreaker::class)->pausedUntil());
    }

    public function test_a_check_with_a_bug_is_not_a_dead_worker(): void
    {
        $this->shops();
        $broken = new class implements Check
        {
            public function look(Proof $proof): iterable
            {
                throw new TypeError('a bug in a check');
            }
        };
        $this->app->bind(Checker::class, fn () => new Checker(['broken' => $broken], 75));
        $this->desk('boss')->start(1);
        for ($try = 0; $try < 4; $try++) {
            $this->work();
            $this->travel(15)->seconds();
        }

        $this->assertSame([PageStatus::Held, 'The check itself failed'], [$this->page()->status, $this->page()->held_because]);
        $this->assertNotContains('taken-over', $this->history());
        $this->assertSame(1, DB::table('failed_jobs')->count());
    }

    /** Two workers look at two pages that read alike, in the same moment. */
    public function test_two_copies_cant_slip_past_each_other(): void
    {
        config(['desk.alike_limit' => 0.45]);
        $this->shops(2);
        $this->desk('boss')->start(1, 2);
        $this->work(queues: ['writing']);
        $this->assertSame(['written' => 2], $this->counts());

        $copies = $this->app->make(Copies::class);
        $meanwhile = fn () => $this->app->call([new CheckDraft(2), 'handle']);
        $slow = new class($copies, $meanwhile) implements Check
        {
            private bool $isFirst = true;

            public function __construct(private readonly Copies $copies, private readonly Closure $meanwhile) {}

            public function look(Proof $proof): iterable
            {
                $found = iterator_to_array($this->copies->look($proof), false);
                if ($this->isFirst) {
                    $this->isFirst = false;
                    ($this->meanwhile)();
                }

                return $found;
            }
        };
        $this->app->bind(Checker::class, fn () => new Checker(['copies' => $slow], 75));
        $this->app->call([new CheckDraft(1), 'handle']);

        $this->assertLessThan(2, $this->counts()['approved'] ?? 0, 'One of the two has to be noticed.');
    }

    public function test_every_job_has_time_for_all_its_requests(): void
    {
        $ai = config('desk.ai.timeout');
        $jobs = [
            'one text' => [new WriteDraft(1), $ai],
            'a picture and a look at it' => [new DrawPicture(1), $ai + config('desk.pictures.look_timeout')],
            'a picture and a page for the website' => [new PublishPage(1), 2 * HttpPress::TIMEOUT],
        ];
        foreach ($jobs as $what => [$job, $needs]) {
            $this->assertGreaterThan($needs, $job->timeout, $what);
            $this->assertLessThan(config('queue.connections.database.retry_after'), $job->timeout, $what);
        }
    }

    public function test_a_rescue_that_was_killed_doesnt_stop_the_next_ones(): void
    {
        $rescue = collect($this->app->make(Schedule::class)->events())->first(fn (Event $event) => str_contains((string) $event->command, 'pages:rescue'));

        $this->assertTrue($rescue?->withoutOverlapping);
        $this->assertSame(1, $rescue->expiresAt, 'minutes');
    }

    public function test_a_long_name_of_a_computer_fits(): void
    {
        $name = (string) getenv('WORKER_NAME');
        putenv('WORKER_NAME=a-computer-with-a-name-that-somebody-thought-about-for-a-long-time-4711');
        try {
            $this->app->forgetInstance(Desk::class);
            $worker = $this->app->make(Desk::class)->worker;
        } finally {
            putenv("WORKER_NAME={$name}");
        }

        $this->assertSame(40, strlen($worker));
        $this->assertStringEndsWith('-4711', $worker);
    }

    public function test_a_long_outage_costs_no_page(): void
    {
        $this->shops();
        $this->world->answers = array_fill(0, 200, World::down());
        $this->desk('boss')->start(1);
        for ($minute = 0; $minute < 90; $minute++) {
            $this->work();
            $this->travel(1)->minutes();
        }
        $this->assertSame(PageStatus::Waiting, $this->page()->status);
        $this->assertGreaterThan(25, count($this->world->asked));

        $this->world->answers = [];
        $this->travel(2)->minutes();
        $this->work();
        $this->assertSame(PageStatus::Live, $this->page()->status);
    }

    public function test_the_command_starts_a_page_again_only_when_it_is_told_to(): void
    {
        $this->shops(4);
        $states = fn () => array_map(fn (int $id) => $this->page($id)->status->value, [1, 2, 3, 4]);
        $this->desk('boss')->hold(2, 'Later');
        $this->desk('boss')->start(3);
        // Page 1 is new when the command looks, and online a moment later.
        $this->rightAfter('/^select .id. from .pages./', function (): void {
            $this->desk('boss')->start(1);
            $this->work();
        });

        Artisan::call('pages:start');
        $this->assertSame(['live', 'held', 'live', 'waiting'], $states());

        Artisan::call('pages:start', ['--again' => true]);
        $this->assertSame(['waiting', 'waiting', 'waiting', 'waiting'], $states());
    }

    public function test_a_missing_fact_is_asked_for_and_not_made_up(): void
    {
        $this->shops();
        $washers = $this->page()->shop()->firstOrFail()->washers();
        $washers->where('kg', 18)->update(['price_sen' => null]);
        $this->desk('boss')->start(1);
        $this->work();

        $page = $this->page();
        $this->assertSame([PageStatus::Held, 'The fact sheet has no price for the 18 kg washer.', 0], [$page->status, $page->held_because, $page->drafts_written]);
        $this->assertSame([], $this->world->asked, 'The AI isn’t even asked.');
    }

    public function test_an_error_that_wont_go_away_holds_the_page_after_three_tries(): void
    {
        $this->shops();
        $this->world->answers = array_fill(0, 9, fn () => Http::response('Wrong key', 401));
        $this->desk('boss')->start(1);

        for ($try = 0; $try < 6; $try++) {
            $this->work();
            $this->travel(15)->seconds();
        }

        $this->assertCount(3, $this->world->asked);
        $this->assertSame(PageStatus::Held, $this->page()->status);
        $this->assertSame('The AI refused the request (error 401)', $this->page()->held_because);
    }

    /** @return array<string, int> */
    private function counts(): array
    {
        return $this->app->make(PageRepository::class)->counts();
    }
}
