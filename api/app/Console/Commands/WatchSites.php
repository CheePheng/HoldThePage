<?php

namespace App\Console\Commands;

use App\Watching\Site;
use App\Watching\Watcher;
use Illuminate\Console\Command;

/** Runs every morning (see .github/workflows/watch.yml). Ends with an error when a site is broken, so that somebody gets a mail. */
final class WatchSites extends Command
{
    protected $signature = 'sites:watch
        {--file= : Compare with the last result in this file, and write the new one there}';

    protected $description = 'Look at the websites in config/watch.php: name, certificate, domain and the page in a real browser';

    public function handle(Watcher $watcher): int
    {
        $file = $this->option('file');
        /** @var array<string, mixed> $before */
        $before = $file !== null && is_file($file) ? json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR) : [];
        $sites = array_map(fn (array $site) => new Site(...$site), array_values(config('watch.sites')));
        $result = $watcher->lookAt($sites, $before);

        $this->table(['Site', '', 'Certificate until', 'Shows up after', 'What to know'], array_map(fn (array $site) => [
            $site['name'], $site['state'], data_get($site, 'certificate.until', '?'), data_get($site, 'browser.largestMs', '?').' ms', implode("\n", $site['says']),
        ], $result['sites']));
        if ($file !== null) {
            file_put_contents($file, json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
        }

        return in_array('broken', array_column($result['sites'], 'state'), true) ? self::FAILURE : self::SUCCESS;
    }
}
