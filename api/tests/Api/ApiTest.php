<?php

namespace Tests\Api;

use App\Enums\PageStatus;
use App\Models\Page;
use App\Models\PageEvent;
use App\Models\Shop;
use App\Support\Breaker;
use App\Writing\FactSheet;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Pagination\Cursor;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Desk\DeskTestCase;
use Tests\Support\World;

final class ApiTest extends DeskTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_nobody_gets_in_without_signing_in(): void
    {
        $this->getJson('/api/desk')->assertUnauthorized();
        $this->postJson('/api/desk/start')->assertUnauthorized();
        $this->postJson('/api/login', ['email' => 'editor@wetcat.test', 'password' => 'wrong'])
            ->assertUnprocessable()->assertJsonPath('message', 'That email and password don’t match.');
    }

    public function test_without_a_token_the_answer_is_401_for_every_client(): void
    {
        $this->get('/api/desk')->assertUnauthorized();
        $this->get('/api/pages/1', ['Accept' => 'text/html'])->assertUnauthorized();
    }

    /** The time an answer takes would tell who has an account, if only a known address cost the work of a password check. */
    public function test_an_unknown_address_costs_as_much_work_as_a_wrong_password(): void
    {
        $hash = Hash::partialMock();
        $hash->shouldReceive('make')->once()->andReturn('a hash');
        $this->postJson('/api/login', ['email' => 'nobody@wetcat.test', 'password' => 'wrong'])->assertUnprocessable();
    }

    /** PHP can compare a password with a zero byte, but not hash it. Only an unknown address would get to the hashing. */
    public function test_a_password_nobody_could_have_gets_the_same_answer_for_every_address(): void
    {
        $answer = fn (string $email) => $this->postJson('/api/login', ['email' => $email, 'password' => "wrong\0word"]);
        $known = $answer('editor@wetcat.test');
        $unknown = $answer('nobody@wetcat.test');

        $this->assertSame([422, 422], [$known->status(), $unknown->status()]);
        $this->assertSame($known->json(), $unknown->json());
    }

    public function test_a_page_number_nobody_could_have_is_not_found(): void
    {
        $this->as($this->signIn('writer'))->getJson('/api/pages/99999999999999999999')->assertNotFound();
        $this->as($this->signIn('writer'))->getJson('/api/pages/999')->assertNotFound();
    }

    /** Two workers save at the same time, and the one with the lower event number is a moment later. */
    public function test_the_board_doesnt_miss_a_change_that_was_saved_late(): void
    {
        $token = $this->signIn('writer');
        $this->desk('boss')->start(1, 2);
        $ask = fn (int $since) => $this->as($token)->getJson("/api/desk?since={$since}")->assertOk();
        $start = $ask(0)->json('cursor');

        PageEvent::query()->create(['id' => $start + 2, 'page_id' => 2, 'what' => 'taken', 'who' => 'quick']);
        $first = $ask($start);
        $this->assertSame(['quick'], array_column($first->json('events'), 'who'));

        PageEvent::query()->create(['id' => $start + 1, 'page_id' => 1, 'what' => 'taken', 'who' => 'slow']);
        $second = $ask($first->json('cursor'));
        $this->assertContains('slow', array_column($second->json('events'), 'who'));
        $this->assertContains(1, array_column($second->json('pages'), 'id'));

        $ask($second->json('cursor'))->assertJsonCount(0, 'pages')->assertJsonCount(0, 'events');
    }

    /** With many workers, the number that is missing may lie far behind the last hundred. */
    public function test_a_late_change_isnt_missed_when_hundreds_of_others_come_first(): void
    {
        $token = $this->signIn('writer');
        $this->desk('boss')->start(1, 2);
        $ask = fn (int $since) => $this->as($token)->getJson("/api/desk?since={$since}")->assertOk();
        $start = $ask(0)->json('cursor');
        for ($i = 2; $i <= 151; $i++) {
            PageEvent::query()->create(['id' => $start + $i, 'page_id' => 2, 'what' => 'taken', 'who' => 'quick']);
        }
        $cursors = ['an open board' => $ask($start)->json('cursor'), 'a new board' => $ask(0)->json('cursor')];

        PageEvent::query()->create(['id' => $start + 1, 'page_id' => 1, 'what' => 'taken', 'who' => 'slow']);
        foreach ($cursors as $board => $cursor) {
            $this->assertContains(1, $ask($cursor)->json('pages.*.id'), $board);
        }
        $ask($start)->assertJsonPath('cursor', $start + 151);
    }

    /** The workers don't wait until the board has read everything it needs for an answer. */
    #[DataProvider('meanwhile')]
    public function test_what_is_saved_while_the_board_reads_is_in_its_next_answer(string $query, int $number): void
    {
        $token = $this->signIn('writer');
        $this->desk('boss')->start(1, 2);
        $ask = fn (int $since) => $this->as($token)->getJson("/api/desk?since={$since}")->assertOk();
        $start = $ask(0)->json('cursor');
        for ($i = 2; $i <= 151; $i++) {
            PageEvent::query()->create(['id' => $start + $i, 'page_id' => 2, 'what' => 'taken']);
        }
        if ($number > 1) {
            PageEvent::query()->create(['id' => $start + 1, 'page_id' => 2, 'what' => 'taken']);
        }
        $this->rightAfter($query, fn () => PageEvent::query()->create(['id' => $start + $number, 'page_id' => 1, 'what' => 'published']));

        $cursor = $ask($start)->json('cursor');
        $next = $ask($cursor);
        $this->assertContains(1, $next->json('pages.*.id'));
        $this->assertLessThan($start + $number, $cursor);
    }

    /** @return iterable<string, array{string, int}> after which query somebody saves, and an event with which number */
    public static function meanwhile(): iterable
    {
        yield 'a new event, when the pages are read' => ['/photos/', 152];
        yield 'a late event, when the pages are read' => ['/photos/', 1];
        yield 'a new event, when only the events are read' => ['/limit 100/', 152];
    }

    /** @param array<string, int> $pauses seconds */
    #[TestWith([['texts' => 50, 'pictures' => 20]])]
    #[TestWith([['texts' => 20, 'pictures' => 50]])]
    public function test_the_board_shows_the_longer_of_two_pauses(array $pauses): void
    {
        $this->freezeTime();
        $token = $this->signIn('writer');
        $until = fn (): ?int => $this->as($token)->getJson('/api/desk')->json('aiPausedUntil');
        $this->assertNull($until());

        foreach ($pauses as $what => $seconds) {
            $breaker = $this->app->make(Breaker::class)->of($what);
            $breaker->failed();
            $breaker->failed();
            $breaker->failed($seconds);
        }

        $this->assertSame(now()->getTimestamp() + 50, $until());
    }

    /** A worker's changes were taken back, and its number is gone for good. */
    public function test_a_number_that_never_comes_doesnt_stop_the_board(): void
    {
        $token = $this->signIn('writer');
        $this->desk('boss')->start(1);
        $ask = fn (int $since) => $this->as($token)->getJson("/api/desk?since={$since}")->assertOk();
        $start = $ask(0)->json('cursor');
        PageEvent::query()->create(['id' => $start + 2, 'page_id' => 1, 'what' => 'taken', 'who' => 'quick']);

        $this->travel(11)->seconds();
        $cursor = $ask($start)->json('cursor');
        $this->assertSame($start + 2, $cursor);
        $ask($cursor)->assertJsonCount(0, 'events');

        for ($i = 0; $i < 100; $i++) {
            PageEvent::query()->create(['page_id' => 1, 'what' => 'taken']);
        }
        $ask($start)->assertJsonPath('cursor', $start + 102);
    }

    public function test_a_board_that_was_away_for_long_gets_the_newest_events(): void
    {
        $token = $this->signIn('writer');
        $this->desk('boss')->start(...range(1, 48));
        for ($i = 0; $i < 100; $i++) {
            PageEvent::query()->create(['page_id' => 1 + $i % 48, 'what' => 'taken']);
        }
        $this->travel(1)->hours();

        [$first, $last] = [PageEvent::query()->min('id'), PageEvent::query()->max('id')];
        $news = $this->as($token)->getJson("/api/desk?since={$first}")->assertOk()->assertJsonCount(48, 'pages')->assertJsonCount(100, 'events');
        $this->assertSame([$last, $last], [$news->json('cursor'), $news->json('events.99.id')]);
    }

    public function test_the_first_number_may_be_any(): void
    {
        $token = $this->signIn('writer');
        PageEvent::query()->create(['id' => 5000, 'page_id' => 1, 'what' => 'taken']);

        $this->as($token)->getJson('/api/desk')->assertOk()->assertJsonPath('cursor', 5000);
    }

    public function test_the_board_never_loads_more_pages_than_fit_on_a_wall(): void
    {
        config(['desk.wall' => 10]);

        $this->as($this->signIn('writer'))->getJson('/api/desk')->assertOk()->assertJsonCount(10, 'pages')->assertJsonPath('counts.new', 48);
    }

    /** The board here does the same as the one in desk.ts. */
    public function test_no_page_on_the_board_keeps_an_old_state_when_many_change_at_once(): void
    {
        config(['desk.wall' => 10]); // instead of making 500 pages
        $token = $this->signIn('writer');
        [$board, $cursor] = [[], 0];
        $look = function () use ($token, &$board, &$cursor): void {
            $news = $this->as($token)->getJson("/api/desk?since={$cursor}")->assertOk();
            $cursor = $news->json('cursor');
            $board = array_column($news->json('pages'), 'status', 'id') + ($news->json('startsOver') ? [] : $board);
        };
        $this->desk('boss')->start(1);
        $look();
        $this->desk('boss')->start(40);
        $look();
        $this->assertSame('waiting', $board[40]);

        foreach ([...range(1, 19), 40] as $id) {
            $this->desk('boss')->hold($id, PageStatus::Writing, 'Later');
        }
        $look();
        $this->assertNotContains('waiting', $board);
    }

    public function test_a_board_that_missed_more_pages_than_it_has_room_for_starts_over(): void
    {
        config(['desk.wall' => 10]);
        $token = $this->signIn('writer');
        $ask = function (int $since) use ($token): TestResponse {
            $this->travel(1)->seconds(); // so that each call writes down when the token was last used

            return $this->as($token)->getJson("/api/desk?since={$since}")->assertOk();
        };
        $this->desk('boss')->start(...range(1, 12));
        $first = PageEvent::query()->min('id');
        // With 500 pages on the wall, too many changed pages always come with more events than a board gets.
        for ($i = 0; $i < 100; $i++) {
            PageEvent::query()->create(['page_id' => 12, 'what' => 'taken']);
        }
        [$new, $tooMany, $fits] = [$ask(0), $ask($first), $ask($first + 1)];

        $fits->assertJsonPath('startsOver', false)->assertJsonPath('pages.*.id', range(3, 12));
        $new->assertJsonPath('startsOver', true)->assertJsonPath('pages.*.id', range(1, 10));
        $this->assertSame($new->json(), $tooMany->json());
        $this->assertSame((int) $fits->headers->get('X-Queries') + 1, (int) $tooMany->headers->get('X-Queries'));
    }

    /** While a board is open, somebody puts an older copy of the database back, or begins with an empty one. */
    public function test_a_board_that_is_ahead_of_the_database_starts_over(): void
    {
        $token = $this->signIn('writer');
        $ask = fn (int $since) => $this->as($token)->getJson("/api/desk?since={$since}")->assertOk();
        $this->desk('boss')->start(1);
        [$copy, $last] = [$this->page()->getAttributes(), PageEvent::query()->max('id')];
        $this->work();
        $cursor = $ask(0)->assertJsonPath('pages.0.status', 'live')->json('cursor');
        $ask($cursor)->assertJsonPath('startsOver', false);

        PageEvent::query()->where('id', '>', $last)->delete();
        Page::query()->whereKey(1)->toBase()->update($copy);
        $ask($cursor)->assertJsonPath('startsOver', true)->assertJsonPath('pages.0.status', 'waiting')->assertJsonPath('cursor', $last);

        PageEvent::query()->delete();
        $ask($last)->assertJsonPath('startsOver', true)->assertJsonCount(48, 'pages')->assertJsonPath('cursor', 0);
    }

    public function test_signing_out_ends_the_token(): void
    {
        $token = $this->signIn('writer');
        $this->as($token)->postJson('/api/logout')->assertNoContent();

        $this->as($token)->getJson('/api/desk')->assertUnauthorized();
    }

    public function test_the_board_takes_the_same_few_queries_for_48_pages_as_for_one(): void
    {
        $token = $this->signIn('writer');
        $this->as($token)->postJson('/api/desk/start')->assertAccepted()->assertJson(['started' => 48]);

        // Each call comes in a new second, so each writes down when the token was last used.
        $this->travel(1)->seconds();
        $all = $this->as($token)->getJson('/api/desk')->assertOk()->assertJsonCount(48, 'pages')->assertJsonPath('counts.waiting', 48);
        $cursor = $all->json('cursor');
        $this->work(jobs: 1);
        $this->travel(1)->seconds();
        $one = $this->as($token)->getJson("/api/desk?since={$cursor}")->assertOk()->assertJsonCount(1, 'pages');

        $this->assertSame($all->headers->get('X-Queries'), $one->headers->get('X-Queries'));
        $this->assertLessThanOrEqual(10, (int) $all->headers->get('X-Queries'));
        $one->assertJsonPath('pages.0.status', 'written');
    }

    public function test_only_the_browser_shows_its_sql(): void
    {
        $token = $this->signIn('writer');
        $this->as($token)->getJson('/api/desk', ['X-Explain' => '1'])->assertOk()->assertHeaderMissing('X-Sql');

        config(['desk.transport' => 'browser']);
        $answer = $this->as($token)->getJson('/api/desk', ['X-Explain' => '1'])->assertOk();
        $queries = json_decode((string) base64_decode((string) $answer->headers->get('X-Sql'), true), true, 512, JSON_THROW_ON_ERROR);
        $this->assertCount((int) $answer->headers->get('X-Queries'), $queries);
        $this->as($token)->getJson('/api/desk')->assertHeaderMissing('X-Sql');
    }

    public function test_a_page_shows_its_facts_its_drafts_and_what_was_wrong(): void
    {
        $page = $this->heldPage();

        $this->as($this->signIn('writer'))->getJson("/api/pages/{$page->id}")->assertOk()
            ->assertJsonPath('facts.Shop', 'Wet Cat Johor Bahru')
            ->assertJsonPath('versions.0.findings.0.said', 'The cheapest')
            ->assertJsonPath('versions.0.copy.headline', 'The cheapest laundry')
            ->assertJsonPath('why', '“The cheapest” is a promise nobody can prove.');
    }

    public function test_only_an_editor_may_publish_a_held_page_and_has_to_say_why(): void
    {
        $page = $this->heldPage();
        $url = "/api/pages/{$page->id}/approval";

        $this->as($this->signIn('writer'))->postJson($url, ['ticket' => $page->ticket, 'reason' => 'I like it'])->assertForbidden();
        $editor = $this->signIn('editor');
        $this->as($editor)->postJson($url, ['ticket' => $page->ticket])->assertUnprocessable();
        $this->as($editor)->postJson($url, ['ticket' => $page->ticket, 'reason' => 'The client can prove it'])->assertOk()->assertJsonPath('status', 'approved');

        $this->work();
        $this->assertSame(PageStatus::Live, $page->refresh()->status);
    }

    public function test_two_people_cannot_undo_each_others_work(): void
    {
        $page = $this->heldPage();
        $token = $this->signIn('writer');

        $this->as($token)->postJson("/api/pages/{$page->id}/another-draft", ['ticket' => $page->ticket])->assertOk();
        $this->as($token)->postJson("/api/pages/{$page->id}/another-draft", ['ticket' => $page->ticket])
            ->assertConflict()->assertJsonPath('message', 'This page is being worked on right now.');

        $this->work();
        $this->assertSame(PageStatus::Live, $page->refresh()->status);
        $this->as($token)->postJson("/api/pages/{$page->id}/another-draft", ['ticket' => 1])
            ->assertConflict()->assertJsonPath('message', 'This page changed since you opened it.');
    }

    /** A check saves its marks when it is done. Whoever opens the page a moment earlier sees a draft without any. */
    public function test_a_page_that_was_opened_before_its_check_cant_be_approved_after_it(): void
    {
        config(['desk.max_drafts' => 1]);
        $opened = null;
        $this->rightAfter('/fingerprints/', function () use (&$opened): void {
            $opened = $this->page()->load('latestDraft.findings');
        });
        $held = $this->heldPage()->load('latestDraft.findings');
        $this->assertSame([PageStatus::Checking, 0], [$opened?->status, $opened?->latestDraft?->findings->count()]);
        $this->assertNotCount(0, $held->latestDraft->findings ?? []);

        $editor = $this->signIn('editor');
        $approve = fn (Page $seen) => $this->as($editor)->postJson('/api/pages/1/approval', ['ticket' => $seen->ticket, 'reason' => 'It looks fine']);
        $approve($opened)->assertConflict()->assertJsonPath('message', 'This page changed since you opened it.');
        $approve($held)->assertOk()->assertJsonPath('status', 'approved');
    }

    public function test_another_draft_of_a_good_page_asks_for_new_words_and_not_for_fixes(): void
    {
        $this->desk('boss')->start(1);
        $this->work();
        $url = '/api/pages/1/another-draft';
        $this->as($this->signIn('writer'))->postJson($url, ['ticket' => $this->page()->ticket])->assertOk();
        $this->work();

        $asked = $this->world->asked;
        $this->assertStringContainsString('another version', (string) data_get(end($asked), 'messages.3.content'));
        $page = $this->page();
        $this->assertSame([PageStatus::Live, 2, 2], [$page->status, $page->drafts_written, $page->revision]);
    }

    public function test_a_person_fills_in_what_the_client_forgot(): void
    {
        $id = Page::query()->whereRelation('shop', 'slug', 'muar')->valueOrFail('id');
        $this->desk('boss')->start($id);
        $this->work();
        $token = $this->signIn('writer');
        $held = $this->as($token)->getJson("/api/pages/{$id}")->assertJsonPath('status', 'held')
            ->assertJsonPath('gaps.0.fact', 'price-15')->assertJsonPath('facts.Washers', '2 of 10 kg (RM 5 a load), 4 of 15 kg (no price)');
        $this->assertStringContainsString('RM 9', (string) $held->json('mail'));

        $url = "/api/pages/{$id}/facts";
        $answer = ['ticket' => $held->json('ticket'), 'fact' => 'price-15'];
        $this->as($token)->putJson($url, [...$answer, 'value' => 'nine'])->assertUnprocessable()->assertJsonPath('message', 'A price looks like 8 or 8.50.');
        $this->as($token)->putJson($url, [...$answer, 'fact' => 'price-99', 'value' => '9'])->assertConflict();
        $this->as($token)->putJson($url, [...$answer, 'value' => 'RM 9'])->assertOk()->assertJsonPath('status', 'waiting');
        $this->work();

        $this->as($token)->getJson("/api/pages/{$id}")->assertJsonPath('status', 'live')->assertJsonPath('gaps', [])
            ->assertJsonPath('mail', null)->assertJsonPath('facts.Washers', '2 of 10 kg (RM 5 a load), 4 of 15 kg (RM 9 a load)');
    }

    public function test_a_missing_price_keeps_a_page_off_the_website_whoever_writes_it(): void
    {
        $id = Page::query()->whereRelation('shop', 'slug', 'muar')->valueOrFail('id');
        $this->desk('boss')->start($id);
        $this->work();
        $editor = $this->signIn('editor');
        $ticket = fn () => $this->page($id)->ticket;

        $copy = World::rightPage(FactSheet::of(Shop::query()->with(['client', 'washers', 'services'])->where('slug', 'muar')->firstOrFail())->toText());
        $this->as($editor)->putJson("/api/pages/{$id}/copy", ['ticket' => $ticket(), 'copy' => $copy])->assertOk();
        $this->work();
        $this->assertSame([PageStatus::Held, 'The fact sheet has no price for the 15 kg washer.'], [$this->page($id)->status, $this->page($id)->held_because]);

        $this->as($editor)->postJson("/api/pages/{$id}/approval", ['ticket' => $ticket(), 'reason' => 'Looks fine to me'])
            ->assertConflict()->assertJsonPath('message', 'The fact sheet has no price for the 15 kg washer.');
        $this->work();
        $this->assertSame([], $this->world->orders);
    }

    public function test_a_text_that_a_person_wrote_is_checked_again_when_the_price_is_known(): void
    {
        $id = Page::query()->whereRelation('shop', 'slug', 'muar')->valueOrFail('id');
        $this->desk('boss')->start($id);
        $this->work();
        $editor = $this->signIn('editor');
        $copy = [...World::rightPage(FactSheet::of(Shop::query()->with(['client', 'washers', 'services'])->where('slug', 'muar')->firstOrFail())->toText()), 'headline' => 'Written by a person'];
        $this->as($editor)->putJson("/api/pages/{$id}/copy", ['ticket' => $this->page($id)->ticket, 'copy' => $copy])->assertOk();
        $this->work();

        $this->as($editor)->putJson("/api/pages/{$id}/facts", ['ticket' => $this->page($id)->ticket, 'fact' => 'price-15', 'value' => '9'])->assertOk();
        $this->work();

        $this->assertSame([], $this->world->asked, 'The AI has nothing to write here.');
        $this->assertSame(PageStatus::Live, $this->page($id)->status);
        $this->assertStringContainsString('Written by a person', $this->world->site['muar']);
    }

    public function test_a_text_that_is_checked_twice_is_corrected_once(): void
    {
        $id = $this->checkedBeforeAndAfterThePriceIsKnown('A 10 kg load costs RM 12.50. Bring your own soap.');
        $this->assertSame('The page says RM 12.50 for 10 kg. The fact sheet says RM 5.', $this->page($id)->held_because);

        $this->as($this->signIn('writer'))->postJson("/api/pages/{$id}/corrections", ['ticket' => $this->page($id)->ticket])->assertOk();
        $this->work();

        preg_match('/A 10 kg load costs [^<]*/', $this->world->site['muar'], $online);
        $this->assertSame([PageStatus::Live, 'A 10 kg load costs RM 5. Bring your own soap.'], [$this->page($id)->status, trim($online[0])]);
    }

    public function test_the_second_check_of_a_text_forgets_what_the_first_one_found(): void
    {
        $id = $this->checkedBeforeAndAfterThePriceIsKnown('A 15 kg load costs RM 9.');

        $this->assertSame(PageStatus::Live, $this->page($id)->status);
        $this->assertSame([], $this->page($id)->latestDraft()->firstOrFail()->findings()->pluck('message')->all());
    }

    public function test_only_what_is_missing_can_be_filled_in(): void
    {
        $this->desk('boss')->start(1);
        $this->work();
        $price = fn () => $this->page()->shop()->firstOrFail()->washers()->where('kg', 12)->value('price_sen');
        $before = $price();

        $this->as($this->signIn('writer'))->putJson('/api/pages/1/facts', ['ticket' => $this->page()->ticket, 'fact' => 'price-12', 'value' => '99'])
            ->assertConflict()->assertJsonPath('message', 'That isn’t missing on the fact sheet.');

        $this->assertSame([$before, PageStatus::Live], [$price(), $this->page()->status]);
    }

    public function test_the_pages_can_start_with_older_instructions(): void
    {
        $token = $this->signIn('editor');
        $this->as($token)->postJson('/api/desk/start', ['prompt' => 99])->assertUnprocessable();
        $this->as($token)->postJson('/api/desk/start', ['prompt' => 1])->assertAccepted();
        $this->work(jobs: 1);

        $this->assertStringContainsString('ranks well on Google', (string) data_get($this->world->asked, '0.messages.0.content'));
    }

    /** Two people press the button. One request has read which pages are new and waits, the other one is quicker. */
    public function test_the_button_leaves_a_page_alone_that_went_online_in_the_meantime(): void
    {
        $token = $this->signIn('writer');
        $this->rightAfter('/^select .id. from .pages. where .status. = \?/', function (): void {
            $this->desk('boss')->start(1);
            $this->work();
        });
        $answer = $this->as($token)->postJson('/api/desk/start')->assertAccepted();

        $this->assertSame(PageStatus::Live, $this->page()->status);
        $answer->assertJson(['started' => 47]);
    }

    public function test_one_click_puts_the_right_prices_in(): void
    {
        $wrong = fn (array $page) => ['intro' => $page['intro'].' A 12 kg load costs RM 99 and an 18 kg load RM 1.20. We close at 9 pm.'] + $page;
        $page = $this->heldPage($wrong);
        $sheet = FactSheet::of($page->shop()->with(['client', 'washers', 'services'])->firstOrFail());
        $this->assertCount(3, $page->latestDraft()->firstOrFail()->findings);

        $this->as($this->signIn('writer'))->postJson("/api/pages/{$page->id}/corrections", ['ticket' => $page->ticket])->assertOk();
        $this->work();

        $intro = $page->latestDraft()->firstOrFail()->pageCopy()->intro;
        $this->assertStringContainsString('A 12 kg load costs '.FactSheet::money($sheet->washers[12]['sen']).' and an 18 kg load '.FactSheet::money($sheet->washers[18]['sen']).'.', $intro);
    }

    public function test_the_held_list_is_paged_by_cursor(): void
    {
        $this->desk('boss')->start(...range(1, 48));
        foreach (range(1, 48) as $id) {
            $this->desk('boss')->hold($id, PageStatus::Writing, 'Later');
        }
        $token = $this->signIn('writer');

        $seen = [];
        $url = '/api/pages?status=held&per_page=20';
        do {
            $answer = $this->as($token)->getJson($url)->assertOk();
            $seen = [...$seen, ...array_column($answer->json('data'), 'id')];
            $url = $answer->json('links.next');
        } while ($url !== null);

        $this->assertCount(48, array_unique($seen));
        $this->as($token)->getJson((string) $answer->json('links.prev'))->assertOk()->assertJsonPath('data.*.id', array_slice($seen, 20, 20));
        $this->as($token)->getJson('/api/pages?status=lost')->assertUnprocessable();
    }

    public function test_a_made_up_cursor_is_refused(): void
    {
        $token = $this->signIn('writer');
        $madeUp = [
            'unreadable' => 'cursor=abc',
            'more than one' => 'cursor[]=abc',
            'with nothing in it' => $this->cursor([]),
            'from another list' => $this->cursor(['name' => 'Muar', 'id' => 4]),
            'without a time' => $this->cursor(['status_at' => null, 'id' => 4]),
            'with a word for the time' => $this->cursor(['status_at' => 'yesterday', 'id' => 4]),
            'with a word for the number' => $this->cursor(['status_at' => '2026-12-25 08:00:00.000', 'id' => 'four']),
        ];

        $answers = array_map(fn (string $cursor) => $this->as($token)->getJson("/api/pages?status=new&{$cursor}")->status(), $madeUp);
        $this->assertSame(array_fill_keys(array_keys($madeUp), 422), $answers);
        $this->as($token)->getJson('/api/pages?status=new&cursor=')->assertOk();
    }

    public function test_the_preview_is_a_whole_page_and_safe(): void
    {
        $page = $this->heldPage(fn (array $page) => ['headline' => 'Hello <script>alert(1)</script>'] + $page);

        $html = $this->as($this->signIn('writer'))->getJson("/api/pages/{$page->id}/preview")->assertOk()->json('html');

        $this->assertStringContainsString('Hello &lt;script&gt;', $html);
        $this->assertStringNotContainsString('<script>alert', $html);
        $this->assertStringContainsString('"@type":"DryCleaningOrLaundry"', $html);
    }

    /** @param (callable(array<string, mixed>): array<string, mixed>)|null $bad */
    private function heldPage(?callable $bad = null): Page
    {
        $bad ??= fn (array $page) => ['headline' => 'The cheapest laundry'] + $page;
        $this->world->answers = [$bad, $bad, $bad];
        $this->desk('boss')->start(1);
        $this->work();
        $this->assertSame(PageStatus::Held, $this->page()->status);

        return $this->page();
    }

    /** @param array<string, mixed> $place */
    private function cursor(array $place): string
    {
        return 'cursor='.(new Cursor($place))->encode();
    }

    /** A person writes the text for Muar while the client's price for 15 kg is missing, and then fills in RM 9. */
    private function checkedBeforeAndAfterThePriceIsKnown(string $sentence): int
    {
        $id = Page::query()->whereRelation('shop', 'slug', 'muar')->valueOrFail('id');
        $this->desk('boss')->start($id);
        $this->work();
        $writer = $this->signIn('writer');
        $copy = World::rightPage(FactSheet::of(Shop::query()->with(['client', 'washers', 'services'])->where('slug', 'muar')->firstOrFail())->toText());
        $copy['sections'][0]['body'] .= " {$sentence}";
        $this->as($writer)->putJson("/api/pages/{$id}/copy", ['ticket' => $this->page($id)->ticket, 'copy' => $copy])->assertOk();
        $this->work();
        $this->as($writer)->putJson("/api/pages/{$id}/facts", ['ticket' => $this->page($id)->ticket, 'fact' => 'price-15', 'value' => '9'])->assertOk();
        $this->work();

        return $id;
    }

    private function signIn(string $who): string
    {
        return $this->withoutToken()->postJson('/api/login', ['email' => "{$who}@wetcat.test", 'password' => DatabaseSeeder::PASSWORD])
            ->assertCreated()->assertJsonPath('role', $who)->json('token');
    }

    private function as(string $token): static
    {
        // Tests share one app between requests, so forget who asked last time.
        $this->app->make('auth')->forgetGuards();

        return $this->withToken($token);
    }
}
