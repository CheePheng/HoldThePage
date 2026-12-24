<?php

namespace Tests\Kill;

use App\Desk\Desk;
use App\Desk\Ticket;
use App\Models\Page;

/** What happens without tickets: every worker that finishes is believed. */
final readonly class CarelessDesk extends Desk
{
    protected function isNewest(Page $page, Ticket $ticket): bool
    {
        return true;
    }
}
