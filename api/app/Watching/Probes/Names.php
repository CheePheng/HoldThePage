<?php

namespace App\Watching\Probes;

use App\Watching\Look;
use App\Watching\Probe;
use App\Watching\Site;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Arr;
use Throwable;

/** DNS: does the name lead anywhere? Asked at two public services, because a new or broken entry isn't the same everywhere. */
final readonly class Names implements Probe
{
    private const array SERVICES = ['Cloudflare' => 'https://cloudflare-dns.com/dns-query', 'Google' => 'https://dns.google/resolve'];

    public function __construct(private Factory $http) {}

    public function look(Site $site): Look
    {
        $lost = [];
        $addresses = 0;
        foreach (self::SERVICES as $service => $url) {
            try {
                $answer = $this->http->accept('application/dns-json')->timeout(10)->retry(2, 500)->get($url, ['name' => $site->host, 'type' => 'A'])->throw();
            } catch (Throwable) {
                // The service has a problem, not the website.
                return new Look(warning: "{$service}’s DNS didn’t answer.");
            }
            // Type 1 is an address. Before it there may be aliases (type 5).
            $found = count(array_filter(Arr::wrap($answer->json('Answer')), fn (mixed $row) => data_get($row, 'type') === 1));
            if ($found === 0) {
                $lost[] = $service;
            }
            $addresses = max($addresses, $found);
        }

        return new Look(['addresses' => $addresses], $lost === [] ? null : "{$site->host} leads nowhere (asked ".implode(' and ', $lost).').');
    }
}
