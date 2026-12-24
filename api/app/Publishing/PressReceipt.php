<?php

namespace App\Publishing;

final readonly class PressReceipt
{
    public function __construct(public string $url, public bool $alreadyThere) {}
}
