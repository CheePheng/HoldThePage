<?php

namespace App\Jobs;

use Illuminate\Http\Client\RequestException;
use Illuminate\Queue\MaxAttemptsExceededException;
use Throwable;

/** Why a job stopped trying, in words for the people at the desk. */
final class GaveUp
{
    public static function because(?Throwable $why): string
    {
        return match (true) {
            $why instanceof RequestException => "The AI refused the request (error {$why->response->status()})",
            $why instanceof MaxAttemptsExceededException => 'The AI never answered',
            default => 'Something broke while it was being made. The log says what',
        };
    }
}
