<?php

namespace App\Writing;

use RuntimeException;
use Throwable;

/** The AI didn't answer: too slow, too busy or down. Worth trying again later. */
final class AiUnavailable extends RuntimeException
{
    public function __construct(string $message, public readonly ?int $retryAfter = null, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
