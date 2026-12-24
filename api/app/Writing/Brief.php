<?php

namespace App\Writing;

/** What the AI gets for one draft. A second try also carries the last draft and what was wrong with it. */
final readonly class Brief
{
    /** @param list<string> $mistakes */
    public function __construct(
        public string $key,
        public string $prompt,
        public FactSheet $sheet,
        public ?PageCopy $lastDraft = null,
        public array $mistakes = [],
    ) {}
}
