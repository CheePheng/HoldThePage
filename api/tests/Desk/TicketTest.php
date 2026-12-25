<?php

namespace Tests\Desk;

use App\Desk\Desk;
use App\Desk\Editor;
use App\Desk\Overtaken;
use App\Enums\PageStatus;
use App\Jobs\PublishPage;
use App\Jobs\WriteDraft;
use App\Models\Page;
use App\Models\User;
use App\Publishing\PageTemplate;
use App\Publishing\Press;
use App\Publishing\PressOrder;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Queue\Queue;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\Support\World;

/** What happens when workers die, hang and come back. */
final class TicketTest extends DeskTestCase
{
    public function test_a_worker_that_comes_back_late_cannot_overwrite_newer_work(): void
    {
        $this->shops();
        $this->desk('boss')->start(1);
        $slow = $this->desk('slow');
        $quick = $this->desk('quick');

        $old = $slow->take(1, PageStatus::Writing);
        // The slow worker hangs, so the queue gives its job to another one.
        $new = $quick->take(1, PageStatus::Writing);
        $this->assertNotNull($old);
        $this->assertNotNull($new);

        $save = fn (string $by) => function (Page $page) use ($by): void {
            $page->drafts()->create(['number' => 1, 'written_by' => $by, 'copy' => []]);
            $page->moveTo(PageStatus::Written);
        };
        $quick->handIn($new, $save('quick'));
        $this->assertOvertaken(fn () => $slow->handIn($old, $save('slow')));

        $this->assertSame(['quick'], $this->page()->drafts()->pluck('written_by')->all());
        $this->assertSame(['queued', 'taken', 'taken-over', 'refused'], $this->history());
    }

    public function test_the_late_worker_is_refused_even_when_it_is_the_first_to_finish(): void
    {
        $this->shops();
        $this->desk('boss')->start(1);
        $old = $this->desk('slow')->take(1, PageStatus::Writing);
        $this->desk('quick')->take(1, PageStatus::Writing);

        $this->assertNotNull($old);
        $this->assertOvertaken(fn () => $this->desk('slow')->handIn($old, fn () => $this->fail('Nothing may be saved')));
        $this->assertSame(PageStatus::Writing, $this->page()->status);
        $this->assertSame('quick', $this->page()->worker);
    }

    public function test_a_page_is_only_taken_from_a_worker_whose_time_is_up(): void
    {
        $this->shops();
        $this->desk('boss')->start(1);
        $take = fn (string $worker) => $this->desk($worker, patience: 88)->take(1, PageStatus::Writing);
        $this->assertNotNull($take('one')); // and then it dies

        $this->travel(87)->seconds();
        $this->assertNull($take('two'));
        $this->travel(1)->seconds();
        $this->assertNotNull($take('two'));

        $this->travel(87)->seconds();
        $this->assertNull($take('three'), 'The second worker has as much time as the first one had.');
        $this->assertSame(['two', 1], [$this->page()->worker, $this->page()->deaths]);
        $this->assertSame(['queued', 'taken', 'taken-over'], $this->history());
    }

    /** A page can have two jobs: pages:rescue sent one, and then the queue gave the lost one to another worker, too. */
    public function test_a_second_job_doesnt_disturb_the_worker_that_has_the_page(): void
    {
        $this->shops();
        $this->desk('boss')->start(1);
        dispatch(new WriteDraft(1));
        $this->world->answers = [function (array $page): array {
            // While this worker waits for the AI, another one finds the second job.
            $this->travel(50)->seconds();
            $this->app->instance(Desk::class, $this->desk('another', patience: 88));
            $this->work(jobs: 1);

            return $page;
        }];

        $this->work();

        $this->assertCount(1, $this->world->asked);
        $this->assertSame(['queued', 'taken', 'written', 'taken', 'passed', 'taken', 'drawn', 'taken', 'published'], $this->history());
        $this->assertSame(0, $this->jobs());
    }

    /** The queue counts in whole seconds, and the page is taken a moment after its job. */
    public function test_whoever_gets_the_job_of_a_dead_worker_gets_the_page_too(): void
    {
        $this->shops();
        $this->travelTo('2027-01-01 12:00:00.999');
        $this->desk('boss')->start(1);
        $this->assertNotNull($this->app->make(Queue::class)->pop('writing'));
        $this->travelTo('2027-01-01 12:00:01.900');
        $this->assertNotNull($this->desk('unlucky')->take(1, PageStatus::Writing));

        $this->travelTo('2027-01-01 12:01:29');
        dispatch(new WriteDraft(1));
        $this->work();
        $this->assertSame(['unlucky', 1], [$this->page()->worker, $this->jobs()], 'The new job changes nothing, and the queue still keeps the old one.');
        $this->travelTo('2027-01-01 12:01:30');
        $this->work();
        $this->assertSame(PageStatus::Live, $this->page()->status);
    }

    public function test_a_job_that_arrives_twice_does_nothing_the_second_time(): void
    {
        $this->shops();
        $this->desk('boss')->start(1);
        $this->work();
        $before = $this->page()->toArray();

        dispatch(new WriteDraft(1));
        dispatch(new PublishPage(1));
        $this->work();

        $this->assertSame($before, $this->page()->toArray());
        $this->assertCount(1, $this->world->asked);
        $this->assertCount(1, $this->world->orders);
    }

    public function test_a_worker_that_dies_after_publishing_doesnt_publish_twice(): void
    {
        $this->shops();
        $this->desk('boss')->start(1);
        $this->work(jobs: 3);
        $this->assertSame(PageStatus::Drawn, $this->page()->status);

        // It sends the page to the website, and dies before it can write that down.
        $press = $this->app->make(Press::class);
        $ticket = $this->desk('unlucky')->take(1, PageStatus::Publishing);
        $this->assertNotNull($ticket);
        $page = Page::query()->with(['latestDraft', 'shop' => ['client', 'washers', 'services']])->findOrFail(1);
        $press->publish(new PressOrder($page->shop->slug, 1, $this->app->make(PageTemplate::class)->render($page)));

        $this->travel(91)->seconds();
        $this->work();

        $this->assertSame(PageStatus::Live, $this->page()->status);
        $this->assertSame(['johor-bahru-r1', 'johor-bahru-r1'], $this->world->orders);
        $this->assertSame(['johor-bahru' => 1], $this->world->online);
        $this->assertSame(1, $this->page()->publications()->count());
        $this->assertTrue($this->page()->events()->get()->last()?->detail['already_there']);
    }

    public function test_a_page_without_a_job_is_rescued(): void
    {
        $this->shops(2);
        // The worker saves the page and dies before the next job reaches the queue.
        $broken = $this->createStub(Dispatcher::class);
        $broken->method('dispatch')->willThrowException(new RuntimeException('killed'));
        $desk = new Desk($this->app->make('db')->connection(), $broken, 'unlucky');
        foreach ([1, 2] as $id) {
            try {
                $desk->start($id);
            } catch (RuntimeException) {
            }
        }
        $this->assertSame(0, $this->jobs());

        Artisan::call('pages:rescue');
        $this->assertSame(0, $this->jobs(), 'It gives a normal hand-over some time first.');

        $this->travel(20)->seconds();
        Artisan::call('pages:rescue');
        Artisan::call('pages:rescue');
        $this->assertSame(2, $this->jobs(), 'One job each, however often it looks.');

        $this->work();
        $this->assertSame(PageStatus::Live, $this->page(1)->status);
        $this->assertSame(PageStatus::Live, $this->page(2)->status);
    }

    public function test_holding_a_page_takes_it_away_from_its_worker(): void
    {
        $this->shops();
        $this->desk('boss')->start(1);
        $ticket = $this->desk('busy')->take(1, PageStatus::Writing);
        $this->desk('boss')->hold(1, PageStatus::Writing, 'Stop');

        $this->assertNotNull($ticket);
        $this->assertOvertaken(fn () => $this->desk('busy')->handIn($ticket, fn () => $this->fail('Nothing may be saved')));
        $this->assertSame(PageStatus::Held, $this->page()->status);
    }

    /** The kill test found this: 2 of 1,000 pages were never finished. */
    public function test_a_late_worker_leaves_the_job_for_when_its_successor_dies(): void
    {
        $this->shops();
        $this->desk('boss')->start(1);
        $this->world->answers = [function (array $page): array {
            // The AI takes so long that the queue gives the job to a second worker, and that one dies with it.
            $this->travel(91)->seconds();
            $this->assertNotNull($this->app->make(Queue::class)->pop('writing'));
            $this->assertNotNull($this->desk('second')->take(1, PageStatus::Writing));

            return $page;
        }];
        $this->work(jobs: 1);
        $this->assertContains('refused', $this->history());
        $this->assertGreaterThanOrEqual(1, $this->jobs(), 'The job is still in the queue.');

        $this->travel(91)->seconds();
        $this->work();
        $this->assertSame(PageStatus::Live, $this->page()->status);
        $this->assertSame(1, $this->page()->drafts()->count());
    }

    public function test_a_page_whose_job_vanished_is_rescued(): void
    {
        $this->shops();
        $this->desk('boss')->start(1);
        $this->desk('unlucky')->take(1, PageStatus::Writing);
        $this->app->make(Queue::class)->clear('writing');

        $this->travel(170)->seconds();
        Artisan::call('pages:rescue');
        $this->assertSame(0, $this->jobs(), 'The queue itself may still give it to another worker.');

        $this->travel(20)->seconds();
        Artisan::call('pages:rescue');
        Artisan::call('pages:rescue');
        $this->assertSame(1, $this->jobs());
        $this->assertSame(1, $this->app->make(Queue::class)->size('rewriting'), 'It doesn’t have to wait behind all the new pages again.');
        $this->work();
        $this->assertSame(PageStatus::Live, $this->page()->status);
    }

    /** The AI is down, or every worker is busy. One worker died, so nobody may count four later. */
    public function test_an_interrupted_page_gets_one_new_job_however_long_it_waits(): void
    {
        $this->shops();
        $this->desk('boss')->start(1);
        $this->assertNotNull($this->app->make(Queue::class)->pop('writing'));
        $this->assertNotNull($this->desk('unlucky')->take(1, PageStatus::Writing));
        for ($minute = 0; $minute < 30; $minute++) {
            $this->travel(1)->minutes();
            Artisan::call('pages:rescue');
        }
        $this->assertSame(2, $this->jobs(), 'The lost one, which the queue still has, and a new one.');

        $this->work();
        $this->assertSame(['queued', 'taken', 'rescued', 'taken-over', 'written', 'taken', 'passed', 'taken', 'drawn', 'taken', 'published'], $this->history());
        $this->assertSame(0, $this->jobs());
    }

    public function test_an_interrupted_page_whose_new_job_vanished_gets_another_one(): void
    {
        $this->shops();
        $this->desk('boss')->start(1);
        $this->desk('unlucky')->take(1, PageStatus::Writing);
        foreach (['writing', 'rewriting'] as $queue) {
            $this->app->make(Queue::class)->clear($queue);
            $this->travel(190)->seconds();
            Artisan::call('pages:rescue');
            Artisan::call('pages:rescue');
            $this->assertSame(1, $this->jobs());
        }

        $this->work();
        $this->assertSame(PageStatus::Live, $this->page()->status);
    }

    public function test_a_waiting_page_whose_job_vanished_is_rescued(): void
    {
        $this->shops();
        $this->desk('boss')->start(1);
        $this->app->make(Queue::class)->clear('writing');

        $this->travel(170)->seconds();
        Artisan::call('pages:rescue');
        $this->assertSame(0, $this->jobs());

        $this->travel(20)->seconds();
        Artisan::call('pages:rescue');
        Artisan::call('pages:rescue');
        $this->assertSame(1, $this->jobs());
        $this->work();
        $this->assertSame(PageStatus::Live, $this->page()->status);
    }

    public function test_a_page_that_only_waits_for_its_turn_is_left_alone(): void
    {
        $this->shops(2);
        $this->desk('boss')->start(1, 2);

        $this->travel(3)->hours();
        Artisan::call('pages:rescue');

        $this->assertSame(2, $this->jobs());
        $this->assertSame(['queued'], $this->history());
    }

    /** The website took the page, nobody heard its answer, and then a person changed the text. */
    public function test_a_corrected_page_never_goes_out_under_a_number_that_was_used(): void
    {
        $this->shops();
        $this->desk('boss')->start(1);
        $this->work(jobs: 3);
        $this->world->loseTheReceipt = true;
        $this->work(jobs: 1);
        $this->assertSame(PageStatus::Drawn, $this->page()->status);
        $this->desk('boss')->hold(1, PageStatus::Publishing, 'The website never answered');

        $user = User::query()->create(['name' => 'Tan', 'email' => 'tan@wetcat.test', 'role' => 'editor', 'password' => 'x']);
        $page = Page::query()->with('latestDraft')->findOrFail(1);
        $copy = $page->latestDraft?->pageCopy()->with('headline', 'Another headline');
        $this->assertNotNull($copy);
        $this->app->make(Editor::class)->rewrite(1, $page->ticket, $user, $copy);
        $this->work();

        $this->assertSame(PageStatus::Live, $this->page()->status);
        $this->assertStringContainsString('Another headline', $this->world->site['johor-bahru']);
        $this->assertSame(['johor-bahru-r1', 'johor-bahru-r2'], $this->world->orders);
    }

    public function test_a_late_worker_that_gets_no_answer_leaves_the_page_to_its_successor(): void
    {
        $this->shops();
        $this->desk('boss')->start(1);
        $second = null;
        $this->world->answers = [function () use (&$second): mixed {
            $second = $this->desk('second')->take(1, PageStatus::Writing);

            return World::down()();
        }];
        $this->work(jobs: 1);

        $this->assertNotNull($second);
        $this->assertSame([PageStatus::Writing, 'second'], [$this->page()->status, $this->page()->worker]);
        $this->travel(60)->seconds();
        $this->work();
        $this->assertCount(1, $this->world->asked, 'Nobody takes the page from the second worker before its time is over.');
        $this->desk('second')->handIn($second, fn (Page $page) => $page->moveTo(PageStatus::Held));
        $this->assertSame(PageStatus::Held, $this->page()->status);
    }

    public function test_a_late_worker_that_fails_for_good_doesnt_stop_the_page(): void
    {
        $this->shops();
        $this->desk('boss')->start(1);
        $refused = fn () => Http::response('Wrong key', 401);
        $this->world->answers = [$refused, $refused, function () use ($refused): mixed {
            $this->desk('second')->take(1, PageStatus::Writing);

            return $refused();
        }];
        for ($try = 0; $try < 3; $try++) {
            $this->work(jobs: 1);
            $this->travel(15)->seconds();
        }

        $this->assertCount(3, $this->world->asked);
        $this->assertSame([PageStatus::Writing, 'second'], [$this->page()->status, $this->page()->worker]);
    }

    private function assertOvertaken(callable $handIn): void
    {
        try {
            $handIn();
        } catch (Overtaken) {
            $this->addToAssertionCount(1);

            return;
        }
        $this->fail('The work was accepted.');
    }
}
