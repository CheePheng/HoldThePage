<?php

namespace Tests\Desk;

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
use App\Models\Draft;
use App\Models\Page;
use App\Models\Photo;
use App\Models\Prompt;
use App\Models\Publication;
use App\Models\Shop;
use App\Publishing\HttpPress;
use App\Repositories\PageRepository;
use App\Support\Breaker;
use Closure;
use Illuminate\Console\Scheduling\Event as Scheduled;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\Queue;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Client\Events\RequestSending;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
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
        $breaker = new Breaker(Cache::store('array'), limit: 3, pause: 10, longestPause: 25);
        $pauses = [];
        for ($failure = 1; $failure <= 6; $failure++) {
            $breaker->failed();
            $pauses[] = $breaker->wait();
        }

        $this->assertSame([0, 0, 10, 20, 25, 25], $pauses);
        $breaker->answered();
        $this->assertSame(0, $breaker->wait());
    }

    /** An AI whose free answers are used up says "come back in an hour". */
    public function test_a_long_pause_isnt_forgotten(): void
    {
        $breaker = $this->app->make(Breaker::class);
        foreach (range(1, 3) as $_) {
            $breaker->failed(3600);
        }
        $this->travel(50)->minutes();

        $this->assertGreaterThan(500, $breaker->wait());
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

    /** Some services say it themselves when their model took too long. */
    public function test_a_timeout_that_the_ai_reports_is_tried_again_too(): void
    {
        $this->shops();
        $this->world->answers = array_fill(0, 3, fn () => Http::response('Request timeout', 408));
        $this->desk('boss')->start(1);
        for ($try = 0; $try < 4; $try++) {
            $this->work();
            $this->travel(1)->minutes();
        }

        $this->assertSame([PageStatus::Live, null], [$this->page()->status, $this->page()->held_because]);
        $this->assertCount(4, $this->world->asked);
    }

    #[TestWith([408])]
    #[TestWith([429])]
    #[TestWith([503])]
    public function test_a_busy_website_gets_the_page_later(int $error): void
    {
        $this->shops();
        $this->world->errors = array_fill(0, 3, $error);
        $this->desk('boss')->start(1);
        for ($try = 0; $try < 4; $try++) {
            $this->work();
            $this->travel(1)->minutes();
        }

        $this->assertSame([PageStatus::Live, null], [$this->page()->status, $this->page()->held_because]);
        $this->assertSame(['johor-bahru-r1'], $this->world->orders);
    }

    /** It takes 20 seconds to hear nothing, and finished pages go before new ones. */
    public function test_a_website_that_hangs_doesnt_stop_the_writing(): void
    {
        $this->shops(12);
        $this->world->errors = array_fill(0, 1000, 503);
        Event::listen(RequestSending::class, fn (RequestSending $sending) => $this->travel(str_contains($sending->request->url(), 'press.test') ? 20 : 5)->seconds());
        $this->desk('boss')->start(...range(1, 12));
        $until = now()->addMinutes(10);
        while (now()->isBefore($until)) {
            $this->work(jobs: 1);
            $this->travel(1)->seconds();
        }

        $this->assertSame(12, Page::query()->where('drafts_written', '>', 0)->count());
    }

    public function test_a_page_that_stops_every_worker_is_held(): void
    {
        $this->shops();
        $this->desk('boss')->start(1);
        foreach (['one', 'two', 'three', 'four'] as $worker) {
            $this->assertNotNull($this->desk($worker)->take(1, PageStatus::Writing)); // and then it dies
        }

        $this->travel(91)->seconds();
        $this->work();

        $this->assertSame(PageStatus::Held, $this->page()->status);
        $this->assertSame('4 workers stopped in the middle of this page', $this->page()->held_because);
        $this->assertSame([], $this->world->asked);
    }

    public function test_a_job_that_doesnt_ask_the_ai_says_nothing_about_it(): void
    {
        $this->shops(2);
        $this->page()->shop()->firstOrFail()->washers()->where('kg', 18)->update(['price_sen' => null]);
        $breaker = $this->app->make(Breaker::class);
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
        $breaker = $this->app->make(Breaker::class);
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
        $this->assertNotNull($this->app->make(Breaker::class)->of('pictures')->pausedUntil());
    }

    public function test_texts_are_written_while_the_ai_for_pictures_is_down(): void
    {
        $this->shops(6);
        $this->desk('boss')->start(1, 2, 3, 4);
        $this->work(queues: ['checking', 'writing']);
        $this->desk('boss')->start(5, 6);
        $this->world->seen = array_fill(0, 50, World::down());

        $this->work();

        $this->assertCount(6, $this->world->asked);
        $this->assertSame(['approved' => 6], $this->counts());
    }

    public function test_pictures_are_drawn_while_the_ai_for_texts_is_down(): void
    {
        $this->shops(4);
        $this->desk('boss')->start(1);
        $this->work(queues: ['checking', 'writing']);
        $this->desk('boss')->start(2, 3, 4);
        $this->world->answers = array_fill(0, 50, World::down());
        $this->work(queues: ['writing']);

        $this->work();

        $this->assertEquals(['live' => 1, 'waiting' => 3], $this->counts());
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

    /**
     * The worker lives on, so nobody has to wait until its time is up, and nobody died.
     *
     * @param  list<string>  $broken  what the database can only do every other time, in each of the four steps
     */
    #[TestWith([['retrieved: '.Shop::class]], 'reading')]
    #[TestWith([['creating: '.Draft::class, 'updating: '.Draft::class, 'creating: '.Photo::class, 'creating: '.Publication::class]], 'saving')]
    public function test_a_worker_with_an_error_gives_the_page_back(array $broken): void
    {
        $this->shops();
        $calls = [];
        foreach ($broken as $what) {
            Event::listen("eloquent.{$what}", function () use ($what, &$calls): void {
                $calls[$what] = ($calls[$what] ?? 0) + 1;
                throw_if($calls[$what] % 2 === 1, RuntimeException::class, 'The database is busy');
            });
        }
        $this->desk('boss')->start(1);
        for ($try = 0; $try < 5; $try++) {
            $this->work();
            $this->travel(3)->seconds();
        }

        $this->assertSame(PageStatus::Live, $this->page()->status);
        $this->assertSame([4, 0], [$this->times('put-back'), $this->times('taken-over')]);
    }

    /** Two workers look at two pages that read alike, in the same moment. */
    /** In MySQL a DELETE that finds nothing locks the gap in which every other check wants to save its marks. */
    public function test_the_first_check_of_a_text_deletes_nothing(): void
    {
        $this->shops();
        $this->desk('boss')->start(1);
        $this->work(jobs: 1);
        $deleted = [];
        DB::listen(function (QueryExecuted $asked) use (&$deleted): void {
            if (preg_match('/^delete from .findings/', $asked->sql) === 1) {
                $deleted[] = $asked->sql;
            }
        });
        $this->work(jobs: 1);

        $this->assertSame([PageStatus::Approved, []], [$this->page()->status, $deleted]);
    }

    public function test_a_draft_knows_the_instructions_it_was_written_with(): void
    {
        $this->shops();
        Artisan::call('pages:start', ['--prompt' => 1]);
        // Somebody chooses other instructions while the AI is being asked.
        $this->rightAfter('/from .prompts/', fn () => Page::query()->update(['prompt_id' => Prompt::query()->where('version', 4)->value('id')]));
        $this->work(jobs: 1);

        $told = data_get($this->world->asked[0], 'messages.0.content');
        $this->assertSame(Prompt::query()->where('body', $told)->value('id'), Draft::query()->sole()->prompt_id);
        $this->assertSame(Prompt::query()->where('version', 1)->value('id'), Draft::query()->sole()->prompt_id);
    }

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
        $rescue = collect($this->app->make(Schedule::class)->events())->first(fn (Scheduled $event) => str_contains((string) $event->command, 'pages:rescue'));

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
        $this->desk('boss')->start(2, 3);
        $this->desk('boss')->hold(2, PageStatus::Writing, 'Later');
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

    /**
     * Thousands of others went first, or no worker ran over the weekend.
     *
     * @param  list<string>  $queues  what was worked on before
     */
    #[TestWith([['nothing yet']], 'for its text')]
    #[TestWith([['checking', 'writing']], 'for its picture')]
    #[TestWith([['drawing', 'checking', 'writing']], 'for the website')]
    public function test_a_page_that_waited_long_for_its_turn_is_not_given_up(array $queues): void
    {
        $this->shops();
        $this->desk('boss')->start(1);
        $this->work(queues: $queues);

        $this->travel(13)->hours();
        $this->work();

        $this->assertSame([PageStatus::Live, null], [$this->page()->status, $this->page()->held_because]);
        $this->assertNotContains('no-picture', $this->history());
        $this->assertSame(1, $this->times('rescued'));
        $this->assertSame(0, $this->jobs());
    }

    /** The computer was switched off while a worker had the page. Nobody knows whether the AI would have answered. */
    public function test_a_page_that_was_interrupted_long_ago_is_not_given_up(): void
    {
        $this->shops();
        $this->desk('boss')->start(1);
        $this->assertNotNull($this->app->make(Queue::class)->pop('writing'));
        $this->assertNotNull($this->desk('unlucky')->take(1, PageStatus::Writing));

        $this->travel(13)->hours();
        $this->work();

        $this->assertSame([PageStatus::Live, null], [$this->page()->status, $this->page()->held_because]);
    }

    /** While the AI is down, workers put most jobs back without asking it. That is no try. */
    public function test_a_page_that_nobody_asked_the_ai_about_is_not_given_up(): void
    {
        $this->shops(5);
        $this->world->answers = array_fill(0, 3, World::down());
        $this->desk('boss')->start(1, 2, 3, 4, 5);
        $this->work();
        $this->assertCount(3, $this->world->asked);

        $this->travel(13)->hours();
        $this->work();

        $this->assertSame([PageStatus::Live, PageStatus::Live], [$this->page(4)->status, $this->page(5)->status]);
    }

    public function test_the_twelve_hours_begin_with_the_first_try(): void
    {
        $this->shops();
        $this->desk('boss')->start(1);
        $this->travel(11 * 60 + 50)->minutes();
        $this->world->answers = array_fill(0, 100, World::down());
        for ($minute = 0; $minute < 60; $minute++) {
            $this->work();
            $this->travel(1)->minutes();
        }
        $this->assertSame(PageStatus::Waiting, $this->page()->status, (string) $this->page()->held_because);

        $this->world->answers = [];
        $this->travel(2)->minutes();
        $this->work();
        $this->assertSame(PageStatus::Live, $this->page()->status);
    }

    /**
     * Its time is only looked at when a job has become too old, so it can be twice as long.
     *
     * @param  int  $hours  that it waited for its first try
     * @param  int  $tries  one an hour
     */
    #[TestWith([0, 13])]
    #[TestWith([13, 13])]
    #[TestWith([2, 24])]
    public function test_a_page_is_given_up_after_at_least_twelve_hours_of_tries(int $hours, int $tries): void
    {
        $this->freezeTime();
        $this->shops();
        $this->desk('boss')->start(1);
        $this->travel($hours)->hours();
        $this->world->answers = array_fill(0, 100, World::down());
        for ($hour = 0; $hour < 30; $hour++) {
            $this->work();
            $this->travel(1)->hours();
        }

        $this->assertSame([PageStatus::Held, 'The AI never answered'], [$this->page()->status, $this->page()->held_because]);
        $this->assertCount($tries, $this->world->asked);
    }

    /** The AI is down for good, and whenever a worker may try, another page is first. */
    public function test_a_page_that_nobody_ever_tries_doesnt_wait_for_ever(): void
    {
        $this->shops();
        $this->desk('boss')->start(1);
        for ($hour = 0; $hour < 30; $hour++) {
            foreach (range(1, 3) as $_) {
                $this->app->make(Breaker::class)->failed();
            }
            $this->work();
            $this->travel(1)->hours();
        }

        $this->assertSame([PageStatus::Held, 'The AI never answered'], [$this->page()->status, $this->page()->held_because]);
        $this->assertSame([0, 1], [count($this->world->asked), $this->times('rescued')]);
    }

    public function test_an_old_job_changes_nothing_when_its_page_is_somewhere_else(): void
    {
        $this->shops(2);
        $this->desk('boss')->start(1, 2);
        dispatch(new WriteDraft(1));
        $this->work(jobs: 1, queues: ['writing']);
        $this->travel(13)->hours();
        $this->assertNotNull($this->desk('busy')->take(2, PageStatus::Writing));

        $this->work(queues: ['rewriting', 'writing']);

        $this->assertSame([PageStatus::Written, PageStatus::Writing], [$this->page(1)->status, $this->page(2)->status]);
        $this->assertSame(1, $this->jobs(), 'Only the first page’s next one.');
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

    private function times(string $what): int
    {
        return count(array_keys($this->history(), $what, true));
    }

    /** @return array<string, int> */
    private function counts(): array
    {
        return $this->app->make(PageRepository::class)->counts();
    }
}
