<?php

namespace App\Watching;

/** What one probe saw. */
final readonly class Look
{
    /** @param array<string, int|string|null> $facts */
    public function __construct(
        public array $facts = [],
        /** Visitors notice this now. */
        public ?string $problem = null,
        /** Nobody notices yet. */
        public ?string $warning = null,
    ) {}
}
