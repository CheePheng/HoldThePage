<?php

namespace Tests\Watching;

use App\Watching\Look;
use App\Watching\Probe;
use App\Watching\Probes\Browser;
use App\Watching\Probes\Certificate;
use App\Watching\Probes\Names;
use App\Watching\Probes\Registration;
use App\Watching\Site;
use App\Watching\Watcher;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The watcher, with invented websites that have something wrong with them. */
final class WatcherTest extends TestCase
{
    private Site $site;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-25 06:00');
        $this->site = new Site('Wet Cat', 'https://shop.wetcat.test/', 'Wet Cat Laundry');
        Http::preventStrayRequests();
    }

    public function test_a_name_that_leads_nowhere(): void
    {
        $there = Http::response(['Status' => 0, 'Answer' => [['type' => 5, 'data' => 'edge.test.'], ['type' => 1, 'data' => '192.0.2.7']]]);
        $gone = Http::response(['Status' => 3]);
        Http::fake(['cloudflare-dns.com/*' => Http::sequence([$there, $there, $gone]), 'dns.google/*' => Http::sequence([$there, $gone, $gone])]);
        $probe = $this->app->make(Names::class);

        $this->assertNull($probe->look($this->site)->problem);
        $this->assertSame('shop.wetcat.test leads nowhere (asked Google).', $probe->look($this->site)->problem);
        $this->assertSame('shop.wetcat.test leads nowhere (asked Cloudflare and Google).', $probe->look($this->site)->problem);
    }

    /** Otherwise everybody would be woken up because a DNS service had a bad minute. */
    public function test_a_dns_service_that_is_down_is_not_the_websites_problem(): void
    {
        Http::fake(['*' => Http::response('', 503)]);

        $look = $this->app->make(Names::class)->look($this->site);
        $this->assertNull($look->problem);
        $this->assertSame('Cloudflare’s DNS didn’t answer.', $look->warning);
    }

    #[DataProvider('registrations')]
    public function test_a_domain_that_runs_out(string $until, ?string $problem, ?string $warning): void
    {
        Http::fake(['rdap.org/domain/wetcat.test' => Http::response([
            'events' => [['eventAction' => 'registration', 'eventDate' => '2020-01-01T00:00:00Z'], ['eventAction' => 'expiration', 'eventDate' => $until]],
            'entities' => [['roles' => ['registrar'], 'vcardArray' => ['vcard', [['version', [], 'text', '4.0'], ['fn', [], 'text', 'Names & Co']]]]],
        ])]);

        $look = $this->app->make(Registration::class)->look($this->site);
        $this->assertSame([$problem, $warning, 'Names & Co'], [$look->problem, $look->warning, $look->facts['registrar']]);
    }

    /** @return iterable<string, array{string, ?string, ?string}> */
    public static function registrations(): iterable
    {
        yield 'next year' => ['2027-12-01T00:00:00Z', null, null];
        yield 'in three weeks' => ['2027-01-15T12:00:00Z', null, 'wetcat.test runs out in 21 days.'];
        yield 'last week' => ['2026-12-18T00:00:00Z', 'wetcat.test ran out on 2026-12-18.', null];
    }

    public function test_a_registry_without_rdap_is_no_news(): void
    {
        Http::fake(['rdap.org/*' => Http::response(['errorCode' => 404], 404)]);

        $this->assertEquals(new Look, $this->app->make(Registration::class)->look($this->site));
    }

    public function test_a_certificate_that_nobody_renewed(): void
    {
        $with = fn (?int $days) => (new class($days) extends Certificate
        {
            public function __construct(private readonly ?int $days) {}

            protected function read(string $host): ?array
            {
                return $this->days === null ? null : ['from' => 'Some Authority', 'until' => (int) now()->addDays($this->days)->timestamp];
            }
        })->look($this->site);

        $this->assertEquals([null, null], [$with(40)->problem, $with(40)->warning]);
        $this->assertSame('The certificate runs out in 6 days, and nobody has renewed it.', $with(6)->warning);
        $this->assertSame('Browsers don’t get a certificate they trust from shop.wetcat.test.', $with(null)->problem);
    }

    /** @param array<string, mixed> $seen */
    #[DataProvider('pages')]
    public function test_what_a_real_browser_sees(array $seen, ?string $problem, ?string $warning): void
    {
        Process::fake(['*' => Process::result((string) json_encode(['status' => 200, 'shows' => true, 'title' => 'Wet Cat', 'largestMs' => 600, 'kilobytes' => 300, 'errors' => [], 'missing' => [], ...$seen]))]);

        $look = $this->app->make(Browser::class)->look($this->site);
        $this->assertSame([$problem, $warning], [$look->problem, $look->warning]);
        Process::assertRan(fn ($process) => array_slice($process->command, 2) === ['https://shop.wetcat.test/', 'Wet Cat Laundry']);
    }

    /** @return iterable<string, array{array<string, mixed>, ?string, ?string}> */
    public static function pages(): iterable
    {
        yield 'a good one' => [[], null, null];
        yield 'an error' => [['status' => 500, 'shows' => false], 'The page answers with error 500.', null];
        // The server says all is well, and visitors see a white page.
        yield 'an empty page' => [['shows' => false], '“Wet Cat Laundry” isn’t on the page.', null];
        yield 'a missing picture' => [['missing' => ['/cat.webp (404)']], null, '1 files didn’t load, such as /cat.webp (404).'];
        yield 'a broken script' => [['errors' => ['TypeError: x is undefined']], null, 'The page reports an error: TypeError: x is undefined'];
        yield 'a slow one' => [['largestMs' => 4210], null, 'It took 4.2 seconds until the page showed up.'];
    }

    public function test_a_browser_that_doesnt_start(): void
    {
        Process::fake(['*' => Process::result(errorOutput: 'no browser here', exitCode: 1)]);

        $this->assertStringContainsString('couldn’t open https://shop.wetcat.test/', (string) $this->app->make(Browser::class)->look($this->site)->problem);
    }

    public function test_it_says_what_changed_since_yesterday(): void
    {
        $day = fn (string $from, int $kilobytes, ?string $problem = null) => new Watcher([
            'certificate' => $this->probe(new Look(['from' => $from])),
            'browser' => $this->probe(new Look(['kilobytes' => $kilobytes, 'title' => 'Wet Cat'], $problem)),
        ]);
        $first = $day('Some Authority', 300)->lookAt([$this->site]);
        $this->assertSame('fine', $first['sites'][0]['state']);

        $this->travel(1)->days();
        $second = $day('Another One', 900)->lookAt([$this->site], $first);
        $this->assertSame('look', $second['sites'][0]['state']);
        $this->assertSame(['The certificate comes from Another One now, not from Some Authority.', 'The page weighs 900 KB. The last time it was 300 KB.'], $second['sites'][0]['says']);

        $this->travel(1)->days();
        $third = $day('Another One', 900, 'It is gone.')->lookAt([$this->site], $second);
        $this->assertSame(['It is gone.'], $third['sites'][0]['says']);
        $this->assertSame(['2026-12-25' => ['Wet Cat' => 'fine'], '2026-12-26' => ['Wet Cat' => 'look'], '2026-12-27' => ['Wet Cat' => 'broken']], $third['days']);
    }

    private function probe(Look $look): Probe
    {
        return new readonly class($look) implements Probe
        {
            public function __construct(private Look $look) {}

            public function look(Site $site): Look
            {
                return $this->look;
            }
        };
    }
}
