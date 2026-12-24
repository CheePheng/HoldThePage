<?php

namespace App\Watching\Probes;

use App\Watching\Look;
use App\Watching\Probe;
use App\Watching\Site;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Throwable;

/** Until when is the domain paid for? RDAP is what replaced WHOIS: the registries answer in JSON. Not all of them do. */
final readonly class Registration implements Probe
{
    private const int EARLY = 30;

    public function __construct(private Factory $http) {}

    public function look(Site $site): Look
    {
        try {
            $answer = $this->http->acceptJson()->timeout(15)->get("https://rdap.org/domain/{$site->domain}");
        } catch (Throwable) {
            return new Look;
        }
        $ends = Arr::first(Arr::wrap($answer->json('events')), fn (mixed $event) => data_get($event, 'eventAction') === 'expiration');
        if (! $answer->ok() || $ends === null) {
            return new Look;
        }
        $until = Carbon::parse((string) data_get($ends, 'eventDate'));
        $days = (int) now()->diffInDays($until);
        $facts = ['until' => $until->toDateString(), 'days' => $days, 'registrar' => $this->registrar(Arr::wrap($answer->json('entities')))];

        return match (true) {
            $days < 0 => new Look($facts, problem: "{$site->domain} ran out on {$facts['until']}."),
            $days < self::EARLY => new Look($facts, warning: "{$site->domain} runs out in {$days} days."),
            default => new Look($facts),
        };
    }

    /** @param array<mixed> $entities */
    private function registrar(array $entities): ?string
    {
        $registrar = Arr::first($entities, fn (mixed $entity) => in_array('registrar', Arr::wrap(data_get($entity, 'roles')), true));
        $name = Arr::first(Arr::wrap(data_get($registrar, 'vcardArray.1')), fn (mixed $line) => data_get($line, 0) === 'fn');

        return $name === null ? null : (string) data_get($name, 3);
    }
}
