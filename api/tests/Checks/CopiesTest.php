<?php

namespace Tests\Checks;

use App\Checking\Checker;
use App\Checking\Lookalikes;
use App\Checking\Proof;
use App\Models\Page;
use App\Writing\FactSheet;
use App\Writing\PageCopy;
use Database\Seeders\PromptSeeder;
use Database\Seeders\ShopSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\World;
use Tests\TestCase;

final class CopiesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PromptSeeder::class);
        (new ShopSeeder)->run(3);
        $this->write(1, World::rightPage($this->sheet(1)->toText()));
    }

    /** One line of its own doesn't make it another page. */
    public function test_the_same_page_with_another_town_and_cat_in_it_is_a_copy(): void
    {
        $copy = PageCopy::fromArray(World::rightPage($this->sheet(2)->toText()));
        $verdict = $this->app->make(Checker::class)->check(new Proof($copy, $this->sheet(2), 2));

        $this->assertSame(['85% of this page is word for word the page for Wet Cat Johor Bahru.'], array_column($verdict->mistakes(), 'message'));
    }

    /** The whole intro is marked for it, and that place may be taken. */
    public function test_a_word_of_praise_in_its_intro_doesnt_hide_a_copy(): void
    {
        $answer = World::rightPage($this->sheet(2)->toText());
        $answer['intro'] .= ' It is a modern shop.';
        $verdict = $this->app->make(Checker::class)->check(new Proof(PageCopy::fromArray($answer), $this->sheet(2), 2));

        $this->assertSame(['copies'], array_column($verdict->mistakes(), 'check'));
    }

    public function test_a_page_in_its_own_words_is_not(): void
    {
        $verdict = $this->app->make(Lookalikes::class)->closest(new Proof(PageCopy::fromArray([
            'title' => 'Laundry in Skudai', 'description' => 'Kopi sleeps here.', 'headline' => 'Kopi’s place',
            'intro' => 'An orange tabby called Kopi sleeps between the baskets. People bring sheets, uniforms and the odd curtain.',
            'sections' => [['heading' => 'Bring the lot', 'body' => 'Curtains fit in the big drum. School uniforms go in the small one, and nobody minds if you read a book until it stops.']],
            'questions' => [['question' => 'Does Kopi bite?', 'answer' => 'No, but Kopi steals socks.']],
        ]), $this->sheet(2), 2));

        $this->assertTrue($verdict === null || $verdict['alike'] < 0.1);
    }

    public function test_a_page_is_never_a_copy_of_its_own_last_draft(): void
    {
        $copy = PageCopy::fromArray(World::rightPage($this->sheet(1)->toText()));

        $this->assertNull($this->app->make(Lookalikes::class)->closest(new Proof($copy, $this->sheet(1), 1)));
    }

    private function sheet(int $page): FactSheet
    {
        return FactSheet::of(Page::query()->with(['shop' => ['client', 'washers', 'services']])->findOrFail($page)->shop);
    }

    /** @param array<string, mixed> $answer */
    private function write(int $page, array $answer): void
    {
        Page::query()->findOrFail($page)->drafts()->create(['number' => 1, 'written_by' => 'test', 'copy' => $answer]);
        $this->app->make(Lookalikes::class)->remember(new Proof(PageCopy::fromArray($answer), $this->sheet($page), $page));
    }
}
