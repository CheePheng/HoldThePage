<?php

namespace Tests\Checks;

use App\Checking\HiddenMistakes;
use Illuminate\Support\Facades\Http;
use Tests\Support\Sheets;
use Tests\TestCase;

final class HiddenMistakesTest extends TestCase
{
    public function test_a_mistake_is_put_into_the_page_and_nothing_else_changes(): void
    {
        $right = Sheets::page();
        $wrong = HiddenMistakes::hide($right, ['field' => 'sections.0.body', 'before' => 'A wash takes 32 minutes.', 'after' => 'A wash takes 23 minutes.', 'what' => 'the time']);

        $this->assertNotNull($wrong);
        $this->assertSame(['sections.0.body'], array_keys(array_diff_assoc($wrong->fields(), $right->fields())));
        $this->assertStringContainsString('A wash takes 23 minutes.', $wrong->fields()['sections.0.body']);
    }

    public function test_a_sentence_that_isnt_on_the_page_or_didnt_change_is_not_used(): void
    {
        $row = ['field' => 'sections.0.body', 'before' => 'A wash takes 32 minutes.', 'after' => 'x', 'what' => ''];

        $this->assertNull(HiddenMistakes::hide(Sheets::page(), [...$row, 'before' => 'A wash takes half an hour.']));
        $this->assertNull(HiddenMistakes::hide(Sheets::page(), [...$row, 'after' => $row['before']]));
        $this->assertNull(HiddenMistakes::hide(Sheets::page(), [...$row, 'field' => 'sections.9.body']));
    }

    public function test_it_shows_the_ai_the_facts_and_the_page(): void
    {
        $said = ['mistakes' => [['field' => 'intro', 'before' => 'a', 'after' => 'b', 'what' => 'c'], ['field' => 'intro']]];
        Http::fake(['ai.test/*' => Http::response(['choices' => [['message' => ['content' => json_encode($said)]]]])]);

        $this->assertSame([$said['mistakes'][0]], $this->app->make(HiddenMistakes::class)->ask('kluang/v4/1/wrong', Sheets::kluang(), Sheets::page()));
        Http::assertSent(fn ($request) => $request->header('X-Request-Key') === ['kluang/v4/1/wrong']
            && str_contains((string) $request->data()['messages'][1]['content'], 'Phone: 07-555 0112')
            && str_contains((string) $request->data()['messages'][1]['content'], 'questions.2.answer: Call 07-555 0112'));
    }
}
