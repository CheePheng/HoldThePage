<?php

namespace App\Desk;

/** Proof that a worker has a page. A page's next ticket makes all earlier ones worthless. */
final readonly class Ticket
{
    public function __construct(public int $pageId, public int $number, public string $worker) {}
}
