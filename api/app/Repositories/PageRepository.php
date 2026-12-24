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
    /** @return Collection<int, Page> the pages with something new since that event, or all of them */
    public function changedSince(int $eventId): Collection
    {
        return Page::query()
            ->with(['shop:id,name,town,slug', 'photo:id,page_id,file'])
            ->when($eventId > 0, fn (Builder $query) => $query->whereIn('id', PageEvent::query()->select('page_id')->where('id', '>', $eventId)))
            ->orderBy('id')
            ->get();
    }

    /** @return Collection<int, PageEvent> oldest first */
    public function eventsSince(int $eventId, int $limit = 40): Collection
    {
        return PageEvent::query()->where('id', '>', $eventId)->orderByDesc('id')->limit($limit)->get()->reverse()->values();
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
     * @return Collection<int, Page>
     */
    public function lost(CarbonInterface $unsentSince, CarbonInterface $unfinishedSince): Collection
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
            ->orderBy('id')
            ->get();
    }
}
