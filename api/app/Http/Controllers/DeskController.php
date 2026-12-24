<?php

namespace App\Http\Controllers;

use App\Ai\AiBreaker;
use App\Desk\Desk;
use App\Enums\PageStatus;
use App\Http\Resources\EventLine;
use App\Http\Resources\PageRow;
use App\Models\Page;
use App\Models\Prompt;
use App\Repositories\PageRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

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
            'cursor' => $pages->goOnFrom($since, $events),
            'aiPausedUntil' => $breaker->pausedUntil(),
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
        $started = $desk->start(...$new->orderBy('id')->pluck('id')->all());

        return response()->json(['started' => $started], 202);
    }
}
