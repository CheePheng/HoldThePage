<?php

namespace App\Watching\Probes;

use App\Watching\Look;
use App\Watching\Probe;
use App\Watching\Site;
use Illuminate\Support\Carbon;

/** Will browsers still trust the site next week? */
class Certificate implements Probe
{
    private const int EARLY = 10;

    final public function look(Site $site): Look
    {
        $certificate = $this->read($site->host);
        if ($certificate === null) {
            return new Look(problem: "Browsers don’t get a certificate they trust from {$site->host}.");
        }
        $until = Carbon::createFromTimestampUTC($certificate['until']);
        $days = (int) now()->diffInDays($until);
        $facts = ['until' => $until->toDateString(), 'days' => $days, 'from' => $certificate['from']];

        return new Look($facts, warning: $days < self::EARLY ? "The certificate runs out in {$days} days, and nobody has renewed it." : null);
    }

    /**
     * Connects like a browser: a certificate that is too old, or for another name, ends the connection.
     *
     * @return array{from: string, until: int}|null
     */
    protected function read(string $host): ?array
    {
        $context = stream_context_create(['ssl' => ['capture_peer_cert' => true, 'peer_name' => $host, 'SNI_enabled' => true]]);
        $connection = @stream_socket_client("ssl://{$host}:443", timeout: 10, context: $context);
        if ($connection === false) {
            return null;
        }
        $certificate = openssl_x509_parse(stream_context_get_params($connection)['options']['ssl']['peer_certificate']);
        fclose($connection);

        return $certificate === false ? null : ['from' => (string) ($certificate['issuer']['O'] ?? $certificate['issuer']['CN'] ?? 'unknown'), 'until' => (int) $certificate['validTo_time_t']];
    }
}
