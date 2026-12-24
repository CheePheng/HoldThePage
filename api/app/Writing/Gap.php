<?php

namespace App\Writing;

/** A fact the client forgot. An AI would make one up, so the page waits until a person has asked. */
final readonly class Gap
{
    public function __construct(
        /** "phone", or "price-15" for the washer of 15 kg */
        public string $fact,
        /** The line of the fact sheet it belongs to. */
        public string $line,
        public string $why,
        public string $question,
    ) {}
}
