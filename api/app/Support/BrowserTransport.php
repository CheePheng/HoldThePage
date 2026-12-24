<?php

namespace App\Support;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;

/**
 * Sends HTTP requests when PHP runs inside a browser, where it has no network of its own: the page around it answers them.
 * Nothing else in the app knows the difference.
 */
final class BrowserTransport
{
    /** @param array<string, mixed> $options */
    public function __invoke(RequestInterface $request, array $options): PromiseInterface
    {
        // Provided by the WebAssembly build of PHP. It pauses this process until the page has an answer.
        $body = (string) $request->getBody();
        $isText = mb_check_encoding($body, 'UTF-8');
        $answer = json_decode((string) \post_message_to_js((string) json_encode([
            'type' => 'http',
            'method' => $request->getMethod(),
            'url' => (string) $request->getUri(),
            'headers' => array_map(fn (array $values) => implode(', ', $values), $request->getHeaders()),
            'body' => $isText ? $body : base64_encode($body),
            'base64' => ! $isText,
            'timeout' => $options['timeout'] ?? 30,
        ])), true);

        if (! is_array($answer) || isset($answer['error'])) {
            return Create::rejectionFor(new ConnectException($answer['error'] ?? 'No answer from the page.', $request));
        }

        return Create::promiseFor(new Response($answer['status'], $answer['headers'] ?? [], $answer['body'] ?? ''));
    }
}
