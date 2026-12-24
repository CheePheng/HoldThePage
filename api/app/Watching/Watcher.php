<?php

namespace App\Watching;

/**
 * Looks at websites every morning and says what is wrong, or will be soon.
 *
 * It also compares each site with the day before. A new certificate authority, or a page that weighs twice as much, is worth
 * a look even when nothing is broken.
 */
final readonly class Watcher
{
    /** Days to remember. */
    private const int DAYS = 60;

    /** @param array<string, Probe> $probes */
    public function __construct(private array $probes) {}

    /**
     * @param  list<Site>  $sites
     * @param  array<string, mixed>  $before  what this returned the last time
     * @return array{at: string, sites: list<array<string, mixed>>, days: array<string, array<string, string>>}
     */
    public function lookAt(array $sites, array $before = []): array
    {
        $last = array_column($before['sites'] ?? [], null, 'name');
        $seen = array_map(fn (Site $site) => $this->visit($site, $last[$site->name] ?? null), $sites);
        $days = [...($before['days'] ?? []), now()->toDateString() => array_column($seen, 'state', 'name')];

        return ['at' => now()->toIso8601String(), 'sites' => $seen, 'days' => array_slice($days, -self::DAYS, preserve_keys: true)];
    }

    /**
     * @param  array<string, mixed>|null  $yesterday
     * @return array<string, mixed>
     */
    private function visit(Site $site, ?array $yesterday): array
    {
        $looks = array_map(fn (Probe $probe) => $probe->look($site), $this->probes);
        $facts = array_map(fn (Look $look) => $look->facts, $looks);
        $problems = array_values(array_filter(array_map(fn (Look $look) => $look->problem, $looks)));
        $warnings = [...array_values(array_filter(array_map(fn (Look $look) => $look->warning, $looks))), ...$this->changes($facts, $yesterday)];

        return [
            'name' => $site->name, 'url' => $site->url,
            'state' => $problems !== [] ? 'broken' : ($warnings !== [] ? 'look' : 'fine'),
            'says' => [...$problems, ...$warnings],
            ...$facts,
        ];
    }

    /**
     * @param  array<string, array<string, int|string|null>>  $now
     * @param  array<string, mixed>|null  $before
     * @return list<string>
     */
    private function changes(array $now, ?array $before): array
    {
        $changes = [];
        foreach (['certificate.from' => 'The certificate comes from %2$s now, not from %1$s.', 'registration.registrar' => 'The domain moved from %1$s to %2$s.', 'browser.title' => 'The title was “%1$s” and is now “%2$s”.'] as $what => $message) {
            [$old, $new] = [data_get($before, $what), data_get($now, $what)];
            if ($old !== null && $new !== null && $old !== $new) {
                $changes[] = sprintf($message, $old, $new);
            }
        }
        [$old, $new] = [(int) data_get($before, 'browser.kilobytes'), (int) data_get($now, 'browser.kilobytes')];
        if ($old > 0 && $new > 2 * $old) {
            $changes[] = "The page weighs {$new} KB. The last time it was {$old} KB.";
        }

        return $changes;
    }
}
