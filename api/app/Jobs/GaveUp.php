<?php

namespace App\Jobs;

use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Support\Str;
use Throwable;

/** Why a job stopped trying, in words for the people at the desk. */
final class GaveUp
{
    /** @param string $who whom the job was asking */
    public static function because(?Throwable $why, string $who = 'The AI'): string
    {
        return match (true) {
            $why instanceof RequestException => "{$who} refused the request (error {$why->response->status()})".self::said($why->response),
            $why instanceof MaxAttemptsExceededException => "{$who} never answered",
            default => 'Something broke while it was being made. The log says what',
        };
    }

    /** Most services say why, in the same place. */
    private static function said(Response $response): string
    {
        $message = $response->json('error.message');

        return is_string($message) && $message !== '' ? ': '.Str::limit($message, 100) : '';
    }
}
