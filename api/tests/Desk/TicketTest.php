<?php

namespace Tests\Desk;

use App\Desk\Desk;
use App\Enums\PageStatus;
use App\Jobs\PublishPage;
use App\Jobs\WriteDraft;
use App\Models\Page;
use App\Publishing\PageTemplate;
use App\Publishing\Press;
use App\Publishing\PressOrder;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;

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
        $this->assertNotNull($quick->handIn($new, $save('quick')));
        $this->assertNull($slow->handIn($old, $save('slow')));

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
        $this->assertNull($this->desk('slow')->handIn($old, fn () => $this->fail('Nothing may be saved')));
        $this->assertSame(PageStatus::Writing, $this->page()->status);
        $this->assertSame('quick', $this->page()->worker);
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
        $this->work(jobs: 2);
        $this->assertSame(PageStatus::Approved, $this->page()->status);

        // It sends the page to the website, and dies before it can write that down.
        $press = $this->app->make(Press::class);
        $ticket = $this->desk('unlucky')->take(1, PageStatus::Publishing);
        $this->assertNotNull($ticket);
        $page = Page::query()->with(['latestDraft', 'shop' => ['client', 'washers', 'services']])->findOrFail(1);
        $press->publish(new PressOrder($page->shop->slug, 1, $this->app->make(PageTemplate::class)->render($page)));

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
        $this->assertSame(0, DB::table('jobs')->count());

        Artisan::call('pages:rescue');
        $this->assertSame(0, DB::table('jobs')->count(), 'It gives a normal hand-over some time first.');

        $this->travel(20)->seconds();
        Artisan::call('pages:rescue');
        Artisan::call('pages:rescue');
        $this->assertSame(2, DB::table('jobs')->count(), 'One job each, however often it looks.');

        $this->work();
        $this->assertSame(PageStatus::Live, $this->page(1)->status);
        $this->assertSame(PageStatus::Live, $this->page(2)->status);
    }

    public function test_holding_a_page_takes_it_away_from_its_worker(): void
    {
        $this->shops();
        $this->desk('boss')->start(1);
        $ticket = $this->desk('busy')->take(1, PageStatus::Writing);
        $this->desk('boss')->hold(1, 'Stop');

        $this->assertNotNull($ticket);
        $this->assertNull($this->desk('busy')->handIn($ticket, fn () => $this->fail('Nothing may be saved')));
        $this->assertSame(PageStatus::Held, $this->page()->status);
    }
}
