<?php

namespace App\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;

/** One way to ask the AI anything: the same timeouts, and the same difference between "try again later" and "our mistake". */
final readonly class AiService
{
    public function __construct(private Factory $http, private string $url, private string $key, private int $timeout) {}

    /**
     * @param  string  $about  what the request is for, such as "muar/v3/1": it shows up in the service's logs
     * @param  array<string, mixed>  $body
     *
     * @throws AiUnavailable when it is worth trying again
     * @throws RequestException when it isn't
     */
    public function post(string $path, string $about, array $body): Response
    {
        try {
            return $this->http
                ->baseUrl($this->url)
                ->withToken($this->key)
                ->withHeaders(['X-Request-Key' => $about])
                ->connectTimeout(5)
                ->timeout($this->timeout)
                ->acceptJson()
                ->post($path, $body)
                ->throw();
        } catch (ConnectionException $e) {
            throw new AiUnavailable('The AI didn’t answer.', previous: $e);
        } catch (RequestException $e) {
            $status = $e->response->status();
            if ($status === 429 || $status >= 500) {
                $wait = $e->response->header('Retry-After');
                throw new AiUnavailable("The AI is busy (error {$status}).", is_numeric($wait) ? (int) $wait : null, $e);
            }
            throw $e; // a wrong key, a bad request: trying again won't help
        }
    }
}
