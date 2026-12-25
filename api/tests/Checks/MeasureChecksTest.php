<?php

namespace Tests\Checks;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\PendingCommand;
use Tests\Support\Sheets;
use Tests\TestCase;

/** Counting hidden mistakes, round by round: the first round led to a new check, so only fresh mistakes can say how good that is. */
final class MeasureChecksTest extends TestCase
{
    use RefreshDatabase;

    private const string PHONE = 'Call us and say hello.';

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        config(['desk.with_gaps' => false]);
        $this->seed(DatabaseSeeder::class);
        $this->folder = sys_get_temp_dir().'/checks-'.bin2hex(random_bytes(4));
        mkdir($this->folder);
        file_put_contents("{$this->folder}/drafts.json", json_encode([
            'kluang/v4/1' => ['answer' => Sheets::plain(self::PHONE)],
            'kluang/v4/1/wrong' => ['answer' => ['mistakes' => [$this->mistake('Call 07-555 9999 and say hello.'), $this->mistake('Call us and say hi.')]]],
            'kluang/v4/1/wrong/2' => ['answer' => ['mistakes' => [$this->mistake('Call us on 07-555 0000.')]]],
        ]));
        file_put_contents("{$this->folder}/rounds.json", json_encode(['1' => [
            'atFirst' => ['on' => '2026-12-25', 'commit' => 'f839a87', 'found' => 0, 'hidden' => 1],
            'noMistakes' => ['kluang/1' => 'The same in other words.'],
        ]]));
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob("{$this->folder}/*") ?: []);
        rmdir($this->folder);
        parent::tearDown();
    }

    public function test_the_newest_round_counts_unless_somebody_asks_for_another(): void
    {
        $this->measure()->expectsOutputToContain('Round 2: 1 of 1 hidden mistakes found on 1 pages. 0 were none')->assertOk();
        $this->measure(['--round' => 1])->expectsOutputToContain('Round 1: 1 of 1 hidden mistakes found on 1 pages. 1 were none')->assertOk();

        $this->assertSame([2, 1, 1], array_values(array_intersect_key($this->written(['--round' => 2]), ['round' => 0, 'hidden' => 0, 'found' => 0])));
    }

    public function test_an_earlier_round_is_told_with_what_was_found_at_first_and_what_is_found_now(): void
    {
        $this->assertSame([['round' => 1, 'on' => '2026-12-25', 'commit' => 'f839a87', 'found' => 0, 'hidden' => 1, 'foundNow' => 1]], $this->written([])['earlier']);
        $this->assertSame([], $this->written(['--round' => 1])['earlier']);
    }

    public function test_a_new_round_gets_mistakes_that_nobody_has_used(): void
    {
        Http::fake(['ai.test/*' => Http::response(['choices' => [['message' => ['content' => json_encode(['mistakes' => [$this->mistake('Call 07-555 1111.')]])]]]])]);

        $this->measure(['--round' => 3, '--ask' => true, '--from' => 10, '--to' => 10])->expectsOutputToContain('Round 3: 1 of 1 hidden mistakes found')->assertOk();

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->header('X-Request-Key') === ['kluang/v4/1/wrong/3']
            && str_contains((string) $request->data()['messages'][1]['content'], 'Call us and say hi.')
            && str_contains((string) $request->data()['messages'][1]['content'], 'Call us on 07-555 0000.'));
    }

    /** @param array<string, mixed> $options */
    private function measure(array $options = []): PendingCommand
    {
        $command = $this->artisan('checks:measure', ['file' => "{$this->folder}/drafts.json", ...$options]);
        assert($command instanceof PendingCommand);

        return $command;
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function written(array $options): array
    {
        $this->measure([...$options, '--json' => "{$this->folder}/result.json"])->run();

        return json_decode((string) file_get_contents("{$this->folder}/result.json"), true);
    }

    /** @return array{field: string, before: string, after: string, what: string} */
    private function mistake(string $after): array
    {
        return ['field' => 'sections.0.body', 'before' => self::PHONE, 'after' => $after, 'what' => 'the phone number'];
    }
}
