<?php

namespace Tests\Api;

use App\Enums\PageStatus;
use App\Models\Page;
use App\Writing\FactSheet;
use Database\Seeders\DatabaseSeeder;
use Tests\Desk\DeskTestCase;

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
