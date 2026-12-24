<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Database\DatabaseManager;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Tells how many database queries an answer took. A list that needs one more query per row shows up here at once. */
final readonly class CountQueries
{
    public function __construct(private DatabaseManager $db) {}

    public function handle(Request $request, Closure $next): Response
    {
        $connection = $this->db->connection();
        $connection->enableQueryLog();
        $connection->flushQueryLog();
        $started = hrtime(true);

        /** @var Response $response */
        $response = $next($request);

        $response->headers->set('X-Queries', (string) count($connection->getQueryLog()));
        $response->headers->set('Server-Timing', 'app;dur='.round((hrtime(true) - $started) / 1e6, 1));
        $connection->disableQueryLog();

        return $response;
    }
}
