<?php

namespace App\Http\Controllers;

use App\Desk\AiBreaker;
use App\Desk\Desk;
use App\Enums\PageStatus;
use App\Http\Resources\EventLine;
use App\Http\Resources\PageRow;
use App\Models\Page;
use App\Repositories\PageRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class DeskController extends Controller
{
    /** Everything the board needs. With `since`, only what changed after that event. */
    public function show(Request $request, PageRepository $pages, AiBreaker $breaker): JsonResponse
    {
        $since = max(0, $request->integer('since'));
        // Events first: a change that lands between the two reads then shows up again next time, instead of never.
        $events = $pages->eventsSince($since);

        return response()->json([
            'counts' => $pages->counts(),
            'pages' => PageRow::collection($pages->changedSince($since)),
            'events' => EventLine::collection($events),
            'cursor' => $events->last()->id ?? $since,
            'aiPausedUntil' => $breaker->pausedUntil(),
        ]);
    }

    /** Sends every page that nobody has started yet. */
    public function start(Desk $desk): JsonResponse
    {
        $this->authorize('edit', Page::class);
        $started = $desk->start(...Page::query()->where('status', PageStatus::New)->orderBy('id')->pluck('id')->all());

        return response()->json(['started' => $started], 202);
    }
}
