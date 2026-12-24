<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Container\Attributes\Config;
use Illuminate\Database\DatabaseManager;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tells how many database queries an answer took. A list that needs one more query per row shows up here at once.
 *
 * In the browser, where the visitor owns the whole server, it also says which ones when asked for them.
 */
final readonly class CountQueries
{
    public function __construct(private DatabaseManager $db, #[Config('desk.transport')] private string $transport) {}

    public function handle(Request $request, Closure $next): Response
    {
        $connection = $this->db->connection();
        $connection->enableQueryLog();
        $connection->flushQueryLog();
        $started = hrtime(true);

        /** @var Response $response */
        $response = $next($request);

        $queries = $connection->getQueryLog();
        $response->headers->set('X-Queries', (string) count($queries));
        if ($this->transport === 'browser' && $request->hasHeader('X-Explain')) {
            $response->headers->set('X-Sql', base64_encode(json_encode(array_column($queries, 'query'), JSON_THROW_ON_ERROR)));
        }
        $response->headers->set('Server-Timing', 'app;dur='.round((hrtime(true) - $started) / 1e6, 1));
        $connection->disableQueryLog();

        return $response;
    }
}
