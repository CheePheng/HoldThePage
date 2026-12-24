<?php

use Illuminate\Support\Facades\Schedule;

// A rescue takes less than a second. If one is killed in the middle, the others wait a minute and not a day.
Schedule::command('pages:rescue')->everyTenSeconds()->withoutOverlapping(1);
Schedule::command('sanctum:prune-expired --hours=24')->daily();
