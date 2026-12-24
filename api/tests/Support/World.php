<?php

namespace Tests\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/** The AI and the client's website, as far as the app can see them. */
final class World
{
    /** @var list<array<string, mixed>> what the AI was asked */
    public array $asked = [];

    /** @var list<string> every request to publish, as "slug-r1" */
    public array $orders = [];

    /** @var array<string, int> the revision that is online, by slug */
    public array $online = [];

    /** @var list<callable(array<string, mixed>): mixed> answers for the next requests: they get the right page and may change it */
    public array $answers = [];

    public static function start(): self
    {
        $world = new self;
        Http::preventStrayRequests();
        Http::fake([
            'ai.test/*' => fn (Request $request) => $world->write($request),
            'press.test/*' => fn (Request $request) => $world->print($request),
        ]);

        return $world;
    }

    private function write(Request $request): mixed
    {
        $this->asked[] = $request->data();
        $page = self::rightPage((string) data_get($request->data(), 'messages.1.content'));
        $answer = array_shift($this->answers);
        $said = $answer === null ? $page : $answer($page);

        return is_array($said) ? Http::response([
            'model' => 'test-model',
            'choices' => [['message' => ['content' => json_encode($said)]]],
            'usage' => ['prompt_tokens' => 400, 'completion_tokens' => 300],
        ]) : $said;
    }

    private function print(Request $request): mixed
    {
        $slug = trim((string) parse_url($request->url(), PHP_URL_PATH), '/');
        $revision = (int) $request->header('X-Revision')[0];
        $this->orders[] = $request->header('Idempotency-Key')[0];
        $already = ($this->online[$slug] ?? 0) >= $revision;
        $this->online[$slug] = max($this->online[$slug] ?? 0, $revision);

        return Http::response(['url' => "https://wetcat.test/{$slug}", 'already' => $already], $already ? 200 : 201);
    }

    public static function down(): callable
    {
        return fn () => Http::response('Service unavailable', 503);
    }

    public static function busy(int $seconds): callable
    {
        return fn () => Http::response('Too many requests', 429, ['Retry-After' => (string) $seconds]);
    }

    public static function silent(): callable
    {
        return fn () => throw new ConnectionException('Operation timed out');
    }

    /**
     * A page that is right for the fact sheet it gets.
     *
     * @return array<string, mixed>
     */
    public static function rightPage(string $sheet): array
    {
        preg_match_all('/^([\w -]+): (.+)$/m', $sheet, $lines);
        $fact = array_combine($lines[1], $lines[2]);
        $street = explode(', ', $fact['Address'])[0];
        $town = explode(', ', $fact['Address'])[1];
        $cat = explode(', ', $fact['Shop cat'])[0];

        return [
            'title' => "Self-service laundry in {$town} | Wet Cat",
            'description' => "Wash and dry your laundry at {$street} in {$town}. Bring the big blankets as well.",
            'headline' => "{$cat} keeps an eye on the washers",
            'intro' => "{$cat} lives at {$fact['Shop']}. The shop is {$fact['Nearby']}, at {$street} in {$town}.",
            'sections' => [
                ['heading' => 'Washing', 'body' => "You put your clothes in, you pay, and you press start. A wash takes {$fact['Wash time']}. Sort dark and light things before you come, then two washers can run side by side and you go home once."],
                ['heading' => 'Drying', 'body' => 'When the wash is done, carry everything over to a dryer. Shake the sheets out first. They dry sooner when they aren’t rolled up, and there is less to iron at home later.'],
                ['heading' => 'Getting here', 'body' => "Look for the cat on the sign. We are {$fact['Nearby']}. If you can’t find the door, call {$fact['Phone']} and somebody will tell you the way."],
            ],
            'questions' => [
                ['question' => 'How long does a wash take?', 'answer' => "{$fact['Wash time']}."],
                ['question' => 'Where exactly are you?', 'answer' => "At {$street} in {$town}."],
                ['question' => 'Is there really a cat?', 'answer' => "Yes. It is called {$cat}, and it doesn’t like being wet."],
            ],
        ];
    }
}
