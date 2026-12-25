<?php

namespace App\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;

/** One way to ask the AI anything: the same timeouts, and the same difference between "try again later" and "our mistake". */
final class AiService
{
    /** Whether the last request got an answer, and be it "no". Null while nobody has asked. */
    public ?bool $answered = null;

    public function __construct(private readonly Factory $http, private readonly string $url, private readonly string $key, private readonly int $timeout) {}

    /**
     * @param  string  $about  what the request is for, such as "muar/v3/1": it shows up in the service's logs
     * @param  array<string, mixed>  $body
     * @param  int|null  $timeout  seconds, when it may take less than usual
     *
     * @throws AiUnavailable when it is worth trying again
     * @throws RequestException when it isn't
     */
    public function post(string $path, string $about, array $body, ?int $timeout = null): Response
    {
        $this->answered = false;
        try {
            $response = $this->http
                ->baseUrl($this->url)
                ->withToken($this->key)
                ->withHeaders(['X-Request-Key' => $about])
                ->connectTimeout(5)
                ->timeout($timeout ?? $this->timeout)
                ->acceptJson()
                ->post($path, $body)
                ->throw();
            $this->answered = true;

            return $response;
        } catch (ConnectionException $e) {
            throw new AiUnavailable('The AI didn’t answer.', previous: $e);
        } catch (RequestException $e) {
            $status = $e->response->status();
            if (in_array($status, [408, 429], true) || $status >= 500) {
                $wait = $e->response->header('Retry-After');
                throw new AiUnavailable("The AI is busy (error {$status}).", is_numeric($wait) ? (int) $wait : null, $e);
            }
            $this->answered = true;
            throw $e; // a wrong key, a bad request: trying again won't help
        }
    }
}
