<?php

namespace App\Http\Controllers;

use App\Desk\Desk;
use App\Enums\PageStatus;
use App\Http\Resources\EventLine;
use App\Http\Resources\PageRow;
use App\Models\Page;
use App\Models\Prompt;
use App\Repositories\PageRepository;
use App\Support\Breaker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class DeskController extends Controller
{
    /**
     * Everything the board needs. With `since`, only what changed after that event.
     *
     * A board starts over when it missed too much, and when it has seen an event that isn't there.
     */
    public function show(Request $request, PageRepository $pages, Breaker $breaker): JsonResponse
    {
        $since = max(0, $request->integer('since'));
        // The pages last: what is saved while all this is read then shows up again next time, instead of never.
        $events = $pages->eventsSince($since);
        if ($since > 0 && $events->isEmpty() && ! $pages->hasEvent($since)) {
            // Somebody put an older copy of the database back. Its next events get lower numbers, and the board would miss them.
            $since = 0;
            $events = $pages->eventsSince($since);
        }
        $cursor = $pages->goOnFrom($since, $events);
        $changed = $since > 0 ? $pages->changedSince($since) : null;

        return response()->json([
            'counts' => $pages->counts(),
            // Whether these are all pages to show from now on. Otherwise they are the ones that changed.
            'startsOver' => $changed === null,
            'pages' => PageRow::collection($changed ?? $pages->onTheWall()),
            'events' => EventLine::collection($events),
            'cursor' => $cursor,
            'aiPausedUntil' => max($breaker->of('texts')->pausedUntil(), $breaker->of('pictures')->pausedUntil()),
        ]);
    }

    /** Sends every page that nobody has started yet. `prompt` picks a version of the instructions, normally the newest. */
    public function start(Request $request, Desk $desk): JsonResponse
    {
        $this->authorize('edit', Page::class);
        $request->validate(['prompt' => ['integer', Rule::exists(Prompt::class, 'version')]]);
        $new = Page::query()->where('status', PageStatus::New);
        if ($request->filled('prompt')) {
            $new->clone()->update(['prompt_id' => Prompt::query()->where('version', $request->integer('prompt'))->firstOrFail()->id]);
        }
        $started = $desk->startNew(...$new->orderBy('id')->pluck('id')->all());

        return response()->json(['started' => $started], 202);
    }
}
