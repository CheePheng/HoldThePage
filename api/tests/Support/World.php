<?php

namespace Tests\Support;

use App\Pictures\Coat;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** The AI and the client's website, as far as the app can see them. */
final class World
{
    /** @var list<array<string, mixed>> what the AI was asked */
    public array $asked = [];

    /** @var list<string> every request to publish, as "slug-r1" */
    public array $orders = [];

    /** @var list<string> what the image model was asked for */
    public array $wishes = [];

    /** @var list<array<string, mixed>|callable(): mixed> what the second model sees in the next pictures, beside a good one */
    public array $seen = [];

    /** @var array<string, int> how often each picture was put on the website, by file name */
    public array $uploads = [];

    /** @var array<string, int> the revision that is online, by slug */
    public array $online = [];

    /** @var array<string, string> what the website shows, by slug */
    public array $site = [];

    /** Whether the website takes the next page and its answer gets lost on the way back. */
    public bool $loseTheReceipt = false;

    /** @var list<int> with which errors the website turns the next requests away */
    public array $errors = [];

    /** @var list<callable(array<string, mixed>): mixed> answers for the next requests: they get the right page and may change it */
    public array $answers = [];

    public static function start(): self
    {
        $world = new self;
        Http::preventStrayRequests();
        Http::fake([
            'ai.test/*' => fn (Request $request) => match (true) {
                str_contains($request->url(), '/images/') => $world->paint($request),
                is_array(data_get($request->data(), 'messages.1.content')) => $world->look($request),
                default => $world->write($request),
            },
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

    private function paint(Request $request): mixed
    {
        $this->wishes[] = (string) $request['prompt'];

        return Http::response(['data' => [['b64_json' => base64_encode("\xFF\xD8 a picture of ".count($this->wishes))]]]);
    }

    /** The coat it sees is the one that was asked for, unless the test says otherwise. */
    private function look(Request $request): mixed
    {
        $picture = base64_decode(Str::after((string) data_get($request->data(), 'messages.1.content.1.image_url.url'), 'base64,'));
        $wish = $this->wishes[(int) Str::afterLast($picture, ' ') - 1];
        $coats = array_filter(Coat::cases(), fn (Coat $coat) => str_contains($wish, " of {$coat->value}"));
        // "a black cat" is part of "a black cat with white paws": the longest one is meant.
        usort($coats, fn (Coat $a, Coat $b) => strlen($b->value) <=> strlen($a->value));
        $seen = array_shift($this->seen) ?? [];
        if (is_callable($seen)) {
            return $seen();
        }

        return Http::response(['choices' => [['message' => ['content' => json_encode([
            'cats' => 1, 'coat' => $coats[0]->value, 'writing' => false, 'people' => false, 'body_is_right' => true, ...$seen,
        ])]]]]);
    }

    private function print(Request $request): mixed
    {
        $error = array_shift($this->errors);
        if ($error !== null) {
            return Http::response('Not now', $error);
        }
        if (str_contains($request->url(), '/photos/')) {
            $file = basename($request->url());
            $this->uploads[$file] = ($this->uploads[$file] ?? 0) + 1;

            return Http::response(['url' => "https://wetcat.test/photos/{$file}"], 201);
        }
        $slug = trim((string) parse_url($request->url(), PHP_URL_PATH), '/');
        $revision = (int) $request->header('X-Revision')[0];
        $this->orders[] = $request->header('Idempotency-Key')[0];
        $already = ($this->online[$slug] ?? 0) >= $revision;
        if (! $already) {
            [$this->online[$slug], $this->site[$slug]] = [$revision, $request->body()];
        }
        if ($this->loseTheReceipt) {
            $this->loseTheReceipt = false;
            throw new ConnectionException('Connection reset');
        }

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
            'intro' => "{$fact['Anything else']} The shop is {$fact['Nearby']}, at {$street} in {$town}.",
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
