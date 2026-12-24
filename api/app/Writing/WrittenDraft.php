<?php

namespace App\Writing;

final readonly class WrittenDraft
{
    public function __construct(
        public PageCopy $copy,
        public string $model,
        public int $tokensIn,
        public int $tokensOut,
        public int $tookMs,
    ) {}
}
