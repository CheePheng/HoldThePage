<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('pages:rescue')->everyTenSeconds()->withoutOverlapping();
Schedule::command('sanctum:prune-expired --hours=24')->daily();
