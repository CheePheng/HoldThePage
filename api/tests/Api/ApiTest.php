<?php

namespace Tests\Api;

use App\Enums\PageStatus;
use App\Models\Page;
use App\Models\PageEvent;
use App\Models\Shop;
use App\Writing\FactSheet;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Hash;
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
    }

    public function test_a_board_that_was_away_for_long_gets_the_newest_events(): void
    {
        $token = $this->signIn('writer');
        $this->desk('boss')->start(...range(1, 48));
        for ($i = 0; $i < 100; $i++) {
            PageEvent::query()->create(['page_id' => 1 + $i % 48, 'what' => 'taken']);
        }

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
        $this->assertLessThanOrEqual(9, (int) $all->headers->get('X-Queries'));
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
            $this->desk('boss')->hold($id, 'Later');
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
        $this->as($token)->getJson('/api/pages?status=lost')->assertUnprocessable();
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
