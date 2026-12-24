<?php

namespace Tests\Desk;

use App\Ai\AiBreaker;
use App\Enums\PageStatus;
use App\Repositories\PageRepository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\World;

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
        $this->assertSame(0, DB::table('jobs')->count());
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
