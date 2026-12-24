<?php

namespace App\Publishing;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;

final readonly class HttpPress implements Press
{
    public function __construct(private Factory $http, private string $url, private string $key) {}

    public function publish(PressOrder $order): PressReceipt
    {
        try {
            $response = $this->http
                ->baseUrl($this->url)
                ->withToken($this->key)
                ->withHeaders(['Idempotency-Key' => $order->key(), 'X-Revision' => (string) $order->revision])
                ->connectTimeout(5)
                ->timeout(20)
                ->withBody($order->html, 'text/html; charset=utf-8')
                ->put("/{$order->slug}");
        } catch (ConnectionException) {
            throw new PressUnavailable('The website didn’t answer.');
        }
        if ($response->status() === 429 || $response->serverError()) {
            throw new PressUnavailable("The website is busy (error {$response->status()}).");
        }
        $response->throw();

        return new PressReceipt((string) $response->json('url'), $response->json('already') === true);
    }
}
