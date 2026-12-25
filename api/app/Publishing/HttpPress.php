<?php

namespace App\Publishing;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Response;

final readonly class HttpPress implements Press
{
    /** Seconds for one request. PublishPage makes two. */
    public const int TIMEOUT = 20;

    public function __construct(private Factory $http, private string $url, private string $key) {}

    public function publish(PressOrder $order): PressReceipt
    {
        $response = $this->put("/{$order->slug}", $order->html, 'text/html; charset=utf-8', [
            'Idempotency-Key' => $order->key(), 'X-Revision' => (string) $order->revision,
        ]);

        return new PressReceipt((string) $response->json('url'), $response->json('already') === true);
    }

    public function upload(string $file, string $bytes): string
    {
        return (string) $this->put("/photos/{$file}", $bytes, 'application/octet-stream', ['Cache-Control' => 'public, max-age=31536000, immutable'])->json('url');
    }

    /** @param array<string, string> $headers */
    private function put(string $path, string $body, string $type, array $headers): Response
    {
        try {
            $response = $this->http->baseUrl($this->url)->withToken($this->key)->withHeaders($headers)
                ->connectTimeout(5)->timeout(self::TIMEOUT)->withBody($body, $type)->put($path);
        } catch (ConnectionException) {
            throw new PressUnavailable('The website didn’t answer.');
        }
        if (in_array($response->status(), [408, 429], true) || $response->serverError()) {
            throw new PressUnavailable("The website is busy (error {$response->status()}).");
        }

        return $response->throw();
    }
}
