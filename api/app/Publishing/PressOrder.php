<?php

namespace App\Publishing;

final readonly class PressOrder
{
    public function __construct(public string $slug, public int $revision, public string $html) {}

    public function key(): string
    {
        return "{$this->slug}-r{$this->revision}";
    }

    public function hash(): string
    {
        return hash('sha256', $this->html);
    }
}
