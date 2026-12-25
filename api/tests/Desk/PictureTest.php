<?php

namespace Tests\Desk;

use App\Desk\Desk;
use App\Enums\PageStatus;
use App\Jobs\DrawPicture;
use App\Pictures\Coat;
use App\Pictures\Picture;
use App\Pictures\Seen;
use App\Pictures\Wish;
use App\Support\Breaker;
use Illuminate\Contracts\Queue\Queue;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\World;

final class PictureTest extends DeskTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->shops();
    }

    public function test_every_page_gets_a_picture_of_its_own_cat(): void
    {
        $this->desk('boss')->start(1);
        $this->work();

        $page = $this->page();
        $this->assertSame(PageStatus::Live, $page->status);
        $this->assertStringContainsString($page->shop->cat_coat, $this->world->wishes[0]);
        $file = (string) $page->photo?->file;
        Storage::disk('local')->assertExists("photos/{$file}");
        $this->assertSame([$file => 1], $this->world->uploads);
        $this->assertSame(['queued', 'taken', 'written', 'taken', 'passed', 'taken', 'drawn', 'taken', 'published'], $this->history());
    }

    public function test_a_wrong_cat_is_drawn_again_in_another_place(): void
    {
        $this->world->seen = [['cats' => 2]];
        $this->desk('boss')->start(1);
        $this->work();

        $this->assertCount(2, $this->world->wishes);
        $this->assertNotSame($this->world->wishes[0], $this->world->wishes[1]);
        $first = $this->page()->photos()->firstOrFail();
        $this->assertSame('There are 2 cats in the picture, and the shop has one', $first->problem);
        $this->assertNull($first->file);
        $this->assertSame(PageStatus::Live, $this->page()->status);
        $this->assertSame(2, $this->page()->photo?->number);
    }

    public function test_after_three_wrong_cats_the_page_goes_online_without_one(): void
    {
        $this->world->seen = array_fill(0, 3, ['cats' => 0]);
        $this->desk('boss')->start(1);
        $this->work();

        $this->assertCount(3, $this->world->wishes);
        $this->assertNull($this->page()->photo);
        $this->assertSame([], $this->world->uploads);
        $this->assertSame(PageStatus::Live, $this->page()->status);
        $this->assertContains('no-picture', $this->history());
    }

    /** Laravel stops a worker whose job takes too long. When that was the last try, the same worker gives the picture up first. */
    public function test_a_picture_that_always_takes_too_long_is_given_up(): void
    {
        $this->desk('boss')->start(1);
        $this->work(jobs: 2);
        $this->app->make(Queue::class)->pop('drawing')?->delete();
        $this->assertNotNull($this->app->make(Desk::class)->take(1, PageStatus::Drawing));

        (new DrawPicture(1))->failed(new TimeoutExceededException);
        $this->work();

        $this->assertSame([PageStatus::Live, null], [$this->page()->status, $this->page()->photo]);
        $this->assertContains('no-picture', $this->history());
    }

    public function test_a_page_goes_online_without_a_picture_when_the_ai_never_comes_back(): void
    {
        $this->freezeTime();
        $this->world->seen = array_fill(0, 100, World::down());
        $this->desk('boss')->start(1);
        for ($hour = 0; $hour < 13; $hour++) {
            $this->work();
            $this->assertSame(PageStatus::Approved, $this->page()->status, "after {$hour} hours");
            $this->travel(1)->hours();
        }
        $this->work();

        $this->assertSame(PageStatus::Live, $this->page()->status);
        $this->assertSame('The AI never answered', $this->page()->events()->firstWhere('what', 'no-picture')?->detail['why']);
    }

    public function test_a_page_with_a_mistake_costs_no_picture(): void
    {
        $this->world->answers = array_fill(0, 3, fn (array $page) => [...$page, 'intro' => 'The best laundry in the world, for RM 99 a load.']);
        $this->desk('boss')->start(1);
        $this->work();

        $this->assertSame(PageStatus::Held, $this->page()->status);
        $this->assertSame([], $this->world->wishes);
    }

    public function test_a_page_keeps_its_picture_when_only_the_text_changes(): void
    {
        $this->desk('boss')->start(1);
        $this->work();
        $this->desk('boss')->start(1);
        $this->work();

        $this->assertSame(2, $this->page()->revision);
        $this->assertCount(1, $this->world->wishes);
    }

    public function test_the_picture_waits_while_the_ai_is_down(): void
    {
        $this->world->seen = [fn () => Http::response('Service unavailable', 503)];
        $this->desk('boss')->start(1);
        $this->work();
        $this->assertSame(PageStatus::Approved, $this->page()->status);
        $this->assertSame(0, $this->page()->photos()->count());

        $this->travel(5)->seconds();
        $this->work();
        $this->assertSame(PageStatus::Live, $this->page()->status);
    }

    public function test_a_picture_that_cannot_be_saved_is_never_put_online_empty(): void
    {
        // A folder with the name of the first picture is in the way. The second one gets another name.
        $names = array_map(fn (int $number) => (new Picture("\xFF\xD8 a picture of {$number}", 'image/jpeg', 'test', 0))->fileName('johor-bahru'), [1, 2]);
        Storage::disk('local')->makeDirectory("photos/{$names[0]}");
        $this->desk('boss')->start(1);
        for ($try = 0; $try < 3; $try++) {
            $this->work();
            $this->travel(15)->seconds();
        }

        $this->assertSame([PageStatus::Live, $names[1]], [$this->page()->status, $this->page()->photo?->file]);
        $this->assertSame([$names[1] => 1], $this->world->uploads);
        $this->assertStringContainsString($names[1], $this->world->site['johor-bahru']);
    }

    public function test_a_page_that_has_its_picture_doesnt_wait_for_the_ai(): void
    {
        $this->desk('boss')->start(1);
        $this->work(jobs: 3);
        $this->assertSame(PageStatus::Drawn, $this->page()->status);
        $this->page()->moveTo(PageStatus::Approved)->save();
        $this->desk('boss')->sendOn($this->page());
        $breaker = $this->app->make(Breaker::class)->of('pictures');
        foreach (range(1, 3) as $_) {
            $breaker->failed(300);
        }

        $this->work();

        $this->assertSame(PageStatus::Live, $this->page()->status);
        $this->assertNotNull($breaker->pausedUntil(), 'Nobody has heard from the AI yet.');
    }

    #[DataProvider('pictures')]
    public function test_what_the_second_model_sees_decides(Seen $seen, ?string $problem): void
    {
        $this->assertSame($problem, $seen->problem(Coat::OrangeTabby));
    }

    /** @return iterable<string, array{Seen, string|null}> */
    public static function pictures(): iterable
    {
        yield 'the right cat' => [new Seen(1, Coat::OrangeTabby, false, false, true), null];
        yield 'a coat people mix up too' => [new Seen(1, Coat::GingerAndWhite, false, false, true), null];
        yield 'another coat' => [new Seen(1, Coat::Black, false, false, true), 'It looks like a black cat, and the shop cat is an orange tabby'];
        yield 'a coat nobody knows' => [new Seen(1, null, false, false, true), 'It looks like another cat, and the shop cat is an orange tabby'];
        yield 'letters' => [new Seen(1, Coat::OrangeTabby, true, false, true), 'There is writing in the picture'];
        yield 'a hand' => [new Seen(1, Coat::OrangeTabby, false, true, true), 'There is a person in the picture'];
        yield 'five legs' => [new Seen(1, Coat::OrangeTabby, false, false, false), 'Something is wrong with the cat’s body'];
    }

    public function test_thirty_shops_in_a_row_ask_for_different_pictures(): void
    {
        $wishes = array_map(fn (int $shop) => Wish::forShop($shop, Coat::Calico, 1), range(1, 30));

        $this->assertCount(30, array_unique($wishes));
        $this->assertStringContainsString('a calico cat with', $wishes[0]);
        $this->assertStringContainsString('of a black cat with white paws with', Wish::forShop(1, Coat::BlackWhitePaws, 1));
    }
}
