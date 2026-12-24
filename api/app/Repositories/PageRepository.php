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
    /** The board shows the last few events. More than this at once only come after a long break. */
    private const int EVENTS = 100;

    /** Seconds after which an event number that is still missing won't come any more. */
    private const int TOO_LATE = 10;

    /** @return Collection<int, Page> the pages with something new since that event, or all that fit on the wall */
    public function changedSince(int $eventId): Collection
    {
        return Page::query()
            ->with(['shop:id,name,town,slug', 'photo:id,page_id,file'])
            ->when($eventId > 0, fn (Builder $query) => $query->whereIn('id', PageEvent::query()->select('page_id')->where('id', '>', $eventId)))
            ->orderBy('id')
            ->limit(config('desk.wall'))
            ->get();
    }

    /** @return Collection<int, PageEvent> oldest first */
    public function eventsSince(int $eventId): Collection
    {
        return PageEvent::query()->where('id', '>', $eventId)->orderByDesc('id')->limit(self::EVENTS)->get()->reverse()->values();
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
        // The first list, and one after a long break, don't begin where the last one ended.
        $last = $eventId > 0 && $events->count() < self::EVENTS ? $eventId : ($events->first()->id ?? 1) - 1;
        foreach ($events as $event) {
            if ($event->id !== $last + 1 && $event->created_at->isAfter(now()->subSeconds(self::TOO_LATE))) {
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
            ->with(['shop:id,name,town,slug', 'photo:id,page_id,file'])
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
     * @param  array<PageStatus>  $withoutJobs  states that wait for a worker, while no queue holds a job for them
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
                ->where('status_at', '<', $unfinishedSince)
                ->where(fn (Builder $sent) => $sent->whereNull('job_sent_at')->orWhere('job_sent_at', '<', $unfinishedSince)))
            ->orWhere(fn (Builder $query) => $query
                ->whereIn('status', $withoutJobs)
                ->where('job_sent_at', '<', $unfinishedSince))
            ->orderBy('id')
            ->limit(500)
            ->get();
    }
}
