<?php

namespace Tests\Desk;

use App\Ai\AiService;
use App\Checking\Checker;
use App\Checking\Proof;
use App\Desk\Desk;
use App\Desk\Editor;
use App\Desk\OutOfTurn;
use App\Enums\PageStatus;
use App\Models\Page;
use App\Models\PageEvent;
use App\Models\User;
use App\Publishing\PageTemplate;
use App\Writing\FactSheet;
use App\Writing\PageCopy;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Http\Client\Events\RequestSending;
use Illuminate\Http\Client\Events\ResponseReceived;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Crew;
use Tests\Support\World;
use Throwable;

/**
 * Everything at once: four workers, the scheduler and a person are busy with the same four pages, while workers are killed or
 * freeze, and the AI and the website fail.
 *
 * Each of them stops after every query and every request. Then a dice decides who goes on, who never does, and what else goes
 * wrong. After the storm everything works again, and every page has to come online, or be held for a true reason.
 *
 * The dice falls the same way for the same seed, so a storm can be played again. When one fails, its log tells what happened when.
 * STORMS=300 plays the seeds from 1 to 300, and --filter "StormTest@storm 137" only one of them.
 */
final class StormTest extends DeskTestCase
{
    /** Seconds in which nobody takes a page from its worker, as in AppServiceProvider. */
    private const int PATIENCE = 88;

    private Crew $crew;

    private int $hired = 0;

    /** @var array<int, array{string, int, int}> by page: who took it last, when, and how many before had stopped in the middle */
    private array $owners = [];

    /** @var list<string> what may not happen begins with "NO!" */
    private array $log = [];

    /** @return iterable<string, array{int}> */
    public static function seeds(): iterable
    {
        foreach (range(1, (int) (getenv('STORMS') ?: 8)) as $seed) {
            yield "storm {$seed}" => [$seed];
        }
    }

    #[DataProvider('seeds')]
    public function test_every_page_survives_a_storm(int $seed): void
    {
        mt_srand($seed);
        $this->crew = new Crew;
        try {
            $this->prepare();
            for ($step = 0; $step < 2500; $step++) {
                $this->throwTheDice();
            }
            $this->calmDown();
            $this->lookAtEverything();
        } catch (Throwable $e) {
            $this->say("NO! {$e}");
        }
        $log = $this->log; // What they do from here on doesn't count.
        $this->crew->finish();

        $problems = array_values(preg_grep('/ NO! /', $log));
        $file = storage_path("logs/storm-{$seed}.txt");
        if ($problems !== []) {
            file_put_contents($file, implode("\n", $log));
        }
        $this->assertSame([], $problems, "Storm {$seed}, step by step: {$file}");
    }

    private function prepare(): void
    {
        $this->travelTo('2026-01-01');
        config(['cache.default' => 'database']); // Redis would forget by the real clock.
        Storage::fake('local');
        $this->shops(4);
        DB::table('washers')->whereIn('shop_id', [2, 3])->update(['price_sen' => null]); // The client forgot them.
        User::query()->create(['name' => 'Tan', 'email' => 'tan@wetcat.test', 'role' => 'editor', 'password' => 'x']);

        // In real life each of them is a process, with its own desk and its own line to the AI. A page is held after two workers and
        // not after four, or that would hardly ever happen.
        $this->app->bind(Desk::class, fn () => $this->desk($this->crew->who ?? 'storm', self::PATIENCE, deaths: 2));
        $ai = $this->app->make(AiService::class);
        $lines = [];
        $this->app->bind(AiService::class, function () use ($ai, &$lines) {
            return $lines[$this->crew->who] ??= clone $ai;
        });
        $this->app->make(Desk::class)->start(1, 2, 3, 4);

        PageEvent::created($this->watch(...));
        Event::listen(RequestSending::class, fn (RequestSending $event) => $this->say($event->request->url()));
        // Never in the middle of a transaction: for everybody else, that happens in one moment or not at all. The test itself is in one.
        $pause = fn () => DB::transactionLevel() === 1 && $this->crew->pause();
        DB::listen($pause);
        Event::listen([TransactionCommitted::class, RequestSending::class, ResponseReceived::class], $pause);

        $this->crew->enter('scheduler', 30, fn () => Artisan::call('pages:rescue'));
        $this->crew->enter('Tan', 15, $this->edit(...));
        for ($i = 0; $i < 4; $i++) {
            $this->hire();
        }
    }

    private function hire(): void
    {
        $worker = (clone $this->app->make('queue.worker'))->setCache(Cache::store());
        $options = new WorkerOptions(sleep: 0);
        $this->crew->enter('w'.++$this->hired, 3, fn () => $worker->runNextJob(config('queue.default'), implode(',', self::QUEUES), $options));
    }

    private function throwTheDice(): void
    {
        $awake = $this->crew->awake();
        $workers = array_values(array_diff($awake, ['scheduler', 'Tan']));
        $dice = mt_rand(1, 1000);
        match (true) {
            $awake === [], $dice <= 80 => $this->travel(mt_rand(1, 5))->seconds(),
            $workers === [], $dice > 110 => $this->crew->goOn($this->oneOf($awake)),
            $dice <= 90 => $this->kill($this->oneOf($workers)),
            $dice <= 98 => $this->freeze(mt_rand(5, 300), $this->oneOf($workers)),
            // Their computer sleeps. The scheduler runs on another one.
            $dice <= 100 => $this->freeze(mt_rand(90, 900), ...array_diff($this->crew->all(), ['scheduler', 'Tan'])),
            default => $this->breakSomething(),
        };
    }

    private function kill(string $worker): void
    {
        $this->say("kills {$worker}");
        $this->crew->kill($worker);
        $this->hire();
    }

    private function freeze(int $seconds, string ...$workers): void
    {
        $this->say('freezes '.implode(', ', $workers)." for {$seconds} s");
        foreach ($workers as $worker) {
            $this->crew->freeze($worker, $seconds);
        }
    }

    /** The next answers of the AI or of the website don't come, or they are no good. */
    private function breakSomething(): void
    {
        $what = $this->oneOf(['no texts', 'wrong texts', 'no pictures', 'wrong pictures', 'no website', 'no receipt']);
        $times = mt_rand(1, 8);
        $this->say($what);
        match ($what) {
            'no texts' => $this->world->answers = array_fill(0, $times, World::down()),
            'wrong texts' => $this->world->answers = array_fill(0, $times, fn (array $page) => ['headline' => 'Open since 1998'] + $page),
            'no pictures' => $this->world->seen = array_fill(0, $times, World::down()),
            'wrong pictures' => $this->world->seen = array_fill(0, $times, ['cats' => 2]),
            'no website' => $this->world->errors = array_fill(0, $times, 503),
            'no receipt' => $this->world->loseTheReceipt = true,
        };
    }

    /** What the person does: opens a page that is held or online, and changes something. */
    private function edit(): void
    {
        $pages = Page::query()->with('shop.client', 'shop.washers', 'shop.services')->whereIn('status', ['held', 'live'])->orderBy('id')->get()->all();
        if ($pages === []) {
            return;
        }
        $page = $this->oneOf($pages);
        $sheet = FactSheet::of($page->shop);
        // Another text every time, and always with a wrong price.
        $text = World::rightPage($sheet->toText());
        $text['headline'] = "{$sheet->catName} says".str_repeat(' meow', $page->ticket);
        $text['sections'][0]['body'] = 'A '.array_key_first($sheet->washers).' kg load costs RM 99. Bring your own soap.';

        $editor = $this->app->make(Editor::class);
        $seen = [$page->id, $page->ticket, User::query()->firstOrFail()];
        try {
            match (mt_rand(1, 4)) {
                1 => $editor->rewrite(...$seen, copy: PageCopy::fromArray($text)),
                2 => $editor->correct(...$seen),
                3 => $editor->sendBack(...$seen),
                4 => $editor->fillIn(...$seen, fact: $sheet->gaps()[0]->fact ?? 'nothing', value: 700),
            };
        } catch (OutOfTurn $e) {
            $this->say("page {$page->id}: {$e->getMessage()}");
        }
    }

    /** Reads every new line in the history of a page. Some things may not happen, not even in a storm. */
    private function watch(PageEvent $event): void
    {
        [$page, $what, $why] = [$event->page_id, $event->what, (string) ($event->detail['why'] ?? '')];
        $this->say("page {$page}: {$what}, ticket {$event->ticket} ".json_encode($event->detail, JSON_UNESCAPED_UNICODE));
        [$owner, $since, $stopped] = $this->owners[$page] ?? ['nobody', 0, 0];
        $isAtIt = in_array($owner, $this->crew->all(), true) && now()->getTimestamp() < $since + self::PATIENCE;
        $isBlamed = str_contains($why, 'workers stopped');

        if (($what === 'taken-over' || $isBlamed) && $isAtIt) {
            $this->say("NO! Page {$page} was taken from {$owner}, who was at it.");
        }
        if ($isBlamed && (int) $why !== $stopped + 1) {
            $this->say("NO! Page {$page}: {$why}. In truth it was ".($stopped + 1).'.');
        }
        if ($what === 'taken' || $what === 'taken-over') {
            $this->owners[$page] = [(string) $event->who, now()->getTimestamp(), $what === 'taken' ? 0 : $stopped + 1];
        } elseif ($what !== 'refused' && preg_match('/^w\d+$/', (string) $event->who) === 1 && $event->who !== $owner) {
            $this->say("NO! {$event->who} changed page {$page}, but {$owner} has it.");
        }
    }

    /** Everything answers again, the frozen ones wake up, and the person goes home. Now all pages have to come to an end. */
    private function calmDown(): void
    {
        $this->say('is over');
        [$this->world->answers, $this->world->seen, $this->world->errors, $this->world->loseTheReceipt] = [[], [], [], false];
        $this->crew->kill('Tan');
        $this->crew->wakeAll();
        $rounds = 0;
        do {
            while ($this->crew->awake() !== []) {
                $this->crew->goOn($this->oneOf($this->crew->awake()));
            }
            $this->travel(10)->seconds();
        } while (++$rounds < 360 && ($this->jobs() > 0 || Page::query()->whereNotIn('status', ['held', 'live'])->exists()));
    }

    private function lookAtEverything(): void
    {
        if ($this->jobs() > 0) {
            $this->say("NO! {$this->jobs()} jobs are left.");
        }
        $rescues = PageEvent::query()->where('what', 'rescued')->get()
            ->countBy(fn (PageEvent $event) => "Page {$event->page_id}, waiting since {$event->detail['waiting_since']},");
        foreach ($rescues->filter(fn (int $times) => $times > 1) as $page => $times) {
            $this->say("NO! {$page} got {$times} new jobs.");
        }
        foreach (DB::table('findings')->groupBy('draft_id', 'field', 'at')->havingRaw('count(*) > 1')->pluck('draft_id') as $draft) {
            $this->say("NO! Draft {$draft} has two findings in the same place.");
        }
        foreach (Page::query()->with('latestDraft', 'photo', 'shop.client', 'shop.washers', 'shop.services')->get() as $page) {
            $whyNot = $this->whyNot($page);
            if (! in_array($page->status, [PageStatus::Held, PageStatus::Live], true)) {
                $this->say("NO! Page {$page->id} is still {$page->status->value}.");
            } elseif ($page->held_because !== $whyNot && ! str_contains((string) $page->held_because, 'workers stopped')) {
                $this->say("NO! Page {$page->id} is {$page->status->value}: \"{$page->held_because}\". The truth is: \"{$whyNot}\".");
            }
            if ($page->status === PageStatus::Live) {
                $photo = $page->photo === null ? null : "https://wetcat.test/photos/{$page->photo->file}";
                $newest = $this->app->make(PageTemplate::class)->render($page, $photo);
                if ($this->world->site[$page->shop->slug] !== $newest) {
                    $this->say("NO! The website doesn't show the newest text and picture of page {$page->id}.");
                }
            }
        }
    }

    /** What keeps this page from going online, if anybody looks at it now. */
    private function whyNot(Page $page): ?string
    {
        $sheet = FactSheet::of($page->shop);
        $gap = $sheet->gaps()[0] ?? null;
        if ($gap !== null || $page->latestDraft === null) {
            return $gap?->why;
        }
        $verdict = $this->app->make(Checker::class)->check(new Proof($page->latestDraft->pageCopy(), $sheet));

        return $verdict->passes() ? null : $verdict->summary();
    }

    private function say(string $what): void
    {
        $this->log[] = now()->format('H:i:s').' '.($this->crew->who ?? 'storm').": {$what}";
    }

    /** @param list<mixed> $things */
    private function oneOf(array $things): mixed
    {
        return $things[mt_rand(0, count($things) - 1)];
    }
}
