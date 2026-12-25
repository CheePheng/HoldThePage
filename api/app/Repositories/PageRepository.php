<?php

namespace App\Repositories;

use App\Enums\PageStatus;
use App\Models\Page;
use App\Models\PageEvent;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** The questions the dashboard and the commands ask about pages. Every list loads its relations in one go. */
final class PageRepository
{
    /** The board shows the last few events. More than this at once come after a long break, or when many workers are busy. */
    private const int EVENTS = 100;

    /** Seconds after which an event number that is still missing won't come any more. */
    private const int TOO_LATE = 10;

    /** What a row on the board shows of the shop and its picture. */
    private const array ROW = ['shop:id,name,town,slug', 'photo:id,page_id,file'];

    /** @return Collection<int, Page> what a new board shows: all that fit on the wall */
    public function onTheWall(): Collection
    {
        return Page::query()->with(self::ROW)->orderBy('id')->limit(config()->integer('desk.wall'))->get();
    }

    /** @return Collection<int, Page>|null the pages with something new since that event, null when they are more than fit on the wall */
    public function changedSince(int $eventId): ?Collection
    {
        $room = config()->integer('desk.wall');
        $pages = Page::query()
            ->whereIn('id', PageEvent::query()->select('page_id')->where('id', '>', $eventId))
            ->orderBy('id')
            ->limit($room + 1)
            ->get();

        return $pages->count() > $room ? null : $pages->load(self::ROW);
    }

    /** @return Collection<int, PageEvent> oldest first */
    public function eventsSince(int $eventId): Collection
    {
        return PageEvent::query()->where('id', '>', $eventId)->orderByDesc('id')->limit(self::EVENTS)->get()->reverse()->values();
    }

    public function hasEvent(int $eventId): bool
    {
        return PageEvent::query()->whereKey($eventId)->exists();
    }

    /**
     * The event to go on from next time: the last one, or the one before a gap.
     *
     * An event gets its number when it is written and shows up when its transaction ends. So of two workers that save at the
     * same time, the one with the lower number may be the later one, and a board that had gone on would never hear of it.
     *
     * @param  Collection<int, PageEvent>  $events  what eventsSince() found
     */
    public function goOnFrom(int $eventId, Collection $events): int
    {
        $longAgo = now()->subSeconds(self::TOO_LATE);
        $first = $events->first();
        if ($first !== null && $events->count() === self::EVENTS && $first->created_at->isAfter($longAgo)) {
            // There were more in the last seconds, and the gap may be among those.
            $eventId = max($eventId, PageEvent::query()->where('created_at', '<=', $longAgo)->orderByDesc('id')->first(['id'])->id ?? 0);
            $more = PageEvent::query()->where('id', '>', $eventId)->where('id', '<', $first->id)->orderBy('id')->get(['id', 'created_at']);
            $events = $more->concat($events);
        }

        // The first list doesn't begin where another one ended.
        $last = $eventId > 0 ? $eventId : ($events->first()->id ?? 1) - 1;
        foreach ($events as $event) {
            if ($event->id !== $last + 1 && $event->created_at->isAfter($longAgo)) {
                return $last;
            }
            $last = $event->id;
        }

        return $last;
    }

    /** @return array<string, int> how many pages are in each state */
    public function counts(): array
    {
        /** @var array<string, int> $counts */
        $counts = Page::query()->toBase()->selectRaw('status, count(*) as pages')->groupBy('status')->pluck('pages', 'status')->all();

        return array_map(intval(...), $counts);
    }

    /**
     * One status at a time, newest first. A cursor continues after the last row, so page 500 is as quick as page 1.
     *
     * @return CursorPaginator<int, Page>
     */
    public function inStatus(PageStatus $status, int $perPage = 50): CursorPaginator
    {
        return Page::query()
            ->with(self::ROW)
            ->where('status', $status)
            ->orderByDesc('status_at')->orderByDesc('id')
            ->cursorPaginate($perPage)->withQueryString();
    }

    /** One page with everything the dashboard shows about it. */
    public function whole(int $pageId): Page
    {
        return Page::query()
            ->with(['prompt:id,version,label', 'drafts.findings', 'photos', 'photo:id,page_id,file', 'events', 'publications', 'shop' => ['client', 'washers', 'services']])
            ->findOrFail($pageId);
    }

    /**
     * Pages that nobody would ever come back to.
     *
     * @param  CarbonInterface  $unsentSince  they have waited since then, and no job was sent for them
     * @param  CarbonInterface  $unfinishedSince  a worker took them before that, and neither it nor its successor finished
     * @param  array<PageStatus>  $withoutJobs  states for whose step no queue holds a job
     * @return Collection<int, Page>
     */
    public function lost(CarbonInterface $unsentSince, CarbonInterface $unfinishedSince, array $withoutJobs): Collection
    {
        $all = collect(PageStatus::cases());

        return Page::query()
            ->where(fn (Builder $query) => $query
                ->whereIn('status', $all->filter(fn (PageStatus $status) => $status->needsWorker()))
                ->whereNull('job_sent_at')
                ->where('status_at', '<', $unsentSince))
            ->orWhere(fn (Builder $query) => $query
                ->whereIn('status', $all->filter(fn (PageStatus $status) => $status->isBeingWorkedOn()))
                // One new job is enough. When nobody gets to it for hours, more of them would only be in each other's way.
                ->whereNull('job_sent_at')
                ->where('status_at', '<', $unfinishedSince))
            ->orWhere(fn (Builder $query) => $query
                ->whereIn('status', $withoutJobs)
                ->where('job_sent_at', '<', $unfinishedSince))
            ->orderBy('id')
            ->limit(500)
            ->get();
    }
}
