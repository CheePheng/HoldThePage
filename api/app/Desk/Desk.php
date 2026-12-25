<?php

namespace App\Desk;

use App\Enums\PageStatus;
use App\Jobs\CheckDraft;
use App\Jobs\DrawPicture;
use App\Jobs\GaveUp;
use App\Jobs\PublishPage;
use App\Jobs\WriteDraft;
use App\Models\Page;
use Closure;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Queue\TimeoutExceededException;
use Throwable;

/**
 * Hands pages out to workers and takes finished work back in.
 *
 * A queue promises that a job runs at least once, not exactly once: when a worker dies or hangs, its job goes to another
 * worker, and the first one may still wake up. So every time a page is taken its ticket number goes up, and work is only
 * accepted with the newest ticket. That is checked under a row lock, in the same transaction that saves the work.
 */
readonly class Desk
{
    /** For so many hours, at least, a page waits for the AI or for the website. */
    public const int HOURS_TO_WAIT = 12;

    /** @param int $patience seconds in which nobody takes a page from the worker that has it */
    public function __construct(
        private ConnectionInterface $db,
        private Dispatcher $queue,
        public string $worker,
        private int $deaths = 4,
        private int $patience = 0,
    ) {}

    /** Puts pages in the queue to be written, from the start or once more. */
    public function start(int ...$pageIds): int
    {
        return $this->startFrom([PageStatus::New, PageStatus::Held, PageStatus::Live], $pageIds);
    }

    /** Only those that are still new when their turn comes. Somebody else may have started them a moment ago. */
    public function startNew(int ...$pageIds): int
    {
        return $this->startFrom([PageStatus::New], $pageIds);
    }

    /**
     * @param  list<PageStatus>  $from  pages in any other state are left alone
     * @param  array<int>  $pageIds
     */
    private function startFrom(array $from, array $pageIds): int
    {
        $started = 0;
        foreach ($pageIds as $pageId) {
            $page = $this->db->transaction(function () use ($from, $pageId): ?Page {
                $page = Page::query()->lockForUpdate()->findOrFail($pageId);
                if (! in_array($page->status, $from, true)) {
                    return null;
                }
                $page->moveTo(PageStatus::Waiting)->fill(['held_because' => null])->save();
                $page->note('queued', null);

                return $page;
            });
            $started += $page !== null && $this->sendOn($page) ? 1 : 0;
        }

        return $started;
    }

    /**
     * Takes a page for one step. Null when the step is already done, or while another worker still has time for it. That makes
     * a job that arrives twice harmless.
     *
     * A page may be the reason why workers die. After a few in a row it is held, or it would stop all of them.
     */
    public function take(int $pageId, PageStatus $step): ?Ticket
    {
        return $this->db->transaction(function () use ($pageId, $step): ?Ticket {
            $page = Page::query()->lockForUpdate()->find($pageId);
            if ($page === null || ! $this->mayTake($page, $step)) {
                return null;
            }

            $from = $page->worker;
            $deaths = $from === null ? 0 : $page->deaths + 1;
            if ($deaths >= $this->deaths) {
                $this->holdNow($page, "{$deaths} workers stopped in the middle of this page");

                return null;
            }
            $page->moveTo($step)->fill(['ticket' => $page->ticket + 1, 'worker' => $this->worker, 'deaths' => $deaths])->save();
            $page->note($from === null ? 'taken' : 'taken-over', $this->worker, ['step' => $step->value, 'from' => $from]);

            return new Ticket($page->id, $page->ticket, $this->worker);
        });
    }

    private function mayTake(Page $page, PageStatus $step): bool
    {
        // When this worker has the page itself, it was started again, or its job ran out of time.
        $isFree = in_array($page->worker, [null, $this->worker], true) || ! $page->status_at->addSeconds($this->patience)->isFuture();

        return $isFree && in_array($page->status, $step->takenFrom(), true);
    }

    /**
     * Saves finished work and passes the page on.
     *
     * @param  Closure(Page): void  $save  changes the page and saves what belongs to it
     *
     * @throws Overtaken when the ticket is no longer the newest: the work is thrown away
     */
    public function handIn(Ticket $ticket, Closure $save): Page
    {
        try {
            $page = $this->db->transaction(function () use ($ticket, $save): ?Page {
                $page = Page::query()->lockForUpdate()->findOrFail($ticket->pageId);
                if (! $this->isNewest($page, $ticket)) {
                    $page->note('refused', $ticket->worker, ['ticket' => $ticket->number]);

                    return null;
                }
                $page->fill(['worker' => null, 'deaths' => 0]);
                $save($page);
                $page->save();

                return $page;
            });
        } catch (Throwable $e) {
            // This worker is done with the page. Without this, the others would think that it is still at it.
            $this->putBack($ticket, GaveUp::because($e));
            throw $e;
        }

        // Outside the transaction, or the note about it would be taken back.
        if ($page === null) {
            throw Overtaken::with($ticket);
        }
        $this->sendOn($page);

        return $page;
    }

    /** The kill test leaves this out in its control run (tests/Kill), to see what it is good for. */
    protected function isNewest(Page $page, Ticket $ticket): bool
    {
        return $page->ticket === $ticket->number;
    }

    /**
     * The step couldn't be done now. The job stays in the queue, so nothing new is sent.
     *
     * @throws Overtaken when the page isn't this worker's any more, and neither is its job
     */
    public function putBack(Ticket $ticket, string $why): void
    {
        $this->whileNewest($ticket, function (Page $page) use ($ticket, $why): void {
            $page->moveTo($page->status->before())->fill(['worker' => null, 'deaths' => 0, 'job_sent_at' => now()])->save();
            $page->note('put-back', $ticket->worker, ['why' => $why]);
        });
    }

    /**
     * The number under which this text goes to the website.
     *
     * The website ignores a number that it has. So a text keeps its number until we know that it arrived, and another text
     * never gets one that was used, not even when nobody heard the website's answer.
     *
     * @throws Overtaken
     */
    public function revisionFor(Ticket $ticket, string $text): int
    {
        $hash = hash('sha256', $text);

        return $this->whileNewest($ticket, function (Page $page) use ($hash): int {
            $isOnItsWay = $page->sent_revision > $page->revision;
            if (! $isOnItsWay || $page->sent_hash !== $hash) {
                $page->fill(['sent_revision' => $page->sent_revision + 1, 'sent_hash' => $hash])->save();
            }

            return $page->sent_revision;
        });
    }

    /**
     * Does something under the page's lock, if the ticket is still the newest.
     *
     * @template T
     *
     * @param  Closure(Page): T  $do
     * @return T
     *
     * @throws Overtaken
     */
    public function whileNewest(Ticket $ticket, Closure $do): mixed
    {
        return $this->db->transaction(function () use ($ticket, $do): mixed {
            $page = Page::query()->lockForUpdate()->findOrFail($ticket->pageId);

            return $this->isNewest($page, $ticket) ? $do($page) : throw Overtaken::with($ticket);
        });
    }

    /**
     * A person changes a page. They must have seen its newest state, and no worker may have it at the moment.
     *
     * @param  Closure(Page): void  $change
     */
    public function decide(int $pageId, int $ticketSeen, Closure $change): Page
    {
        $page = $this->db->transaction(function () use ($pageId, $ticketSeen, $change): Page {
            $page = Page::query()->lockForUpdate()->findOrFail($pageId);
            if ($page->status !== PageStatus::Held && $page->status !== PageStatus::Live) {
                throw new OutOfTurn('This page is being worked on right now.');
            }
            if ($page->ticket !== $ticketSeen) {
                throw new OutOfTurn('This page changed since you opened it.');
            }
            $page->ticket++;
            $change($page);
            $page->save();

            return $page;
        });
        $this->sendOn($page);

        return $page;
    }

    /** Nobody could do this step, so the page waits until a person decides. */
    public function hold(int $pageId, PageStatus $step, string $why): void
    {
        $this->db->transaction(function () use ($pageId, $step, $why): void {
            $page = Page::query()->lockForUpdate()->findOrFail($pageId);
            if ($this->mayTake($page, $step)) {
                $this->holdNow($page, $why);
            }
        });
    }

    /** The ticket goes up too, so a worker that still has the page can't hand it in after this. */
    private function holdNow(Page $page, string $why): void
    {
        $page->moveTo(PageStatus::Held)->fill(['held_because' => $why, 'worker' => null, 'deaths' => 0, 'ticket' => $page->ticket + 1])->save();
        $page->note('held', null, ['why' => $why]);
    }

    /**
     * Sends another job when the last one was too old. False when it wasn't, or when the page has gone on or had its time.
     *
     * A job's hours begin when it is sent, but the page may have waited that long behind others, or no worker was running. So
     * the page's own begin with the first try that failed. Only a job that is too old asks for them, so it can be twice as long.
     */
    public function sendAgain(int $pageId, PageStatus $step, ?Throwable $why): bool
    {
        // A timeout is one of those exceptions, too, but then a worker was at it.
        $wasTooOld = $why instanceof MaxAttemptsExceededException && ! $why instanceof TimeoutExceededException;
        $page = Page::query()->findOrFail($pageId);
        if (! $wasTooOld || ! $this->mayTake($page, $step) || $page->stuckSince()?->isBefore(now()->subHours(self::HOURS_TO_WAIT))) {
            return false;
        }
        $this->rescue($page);

        return true;
    }

    /** A page that lost its job gets a new one. It has waited once, so it goes before the others. */
    public function rescue(Page $page): void
    {
        $page->note('rescued', null, ['waiting_since' => $page->status_at->toIso8601String()]);
        $this->sendOn($page, isFirst: true);
    }

    /**
     * Puts the job for the page's next step in the queue.
     *
     * The page was saved first and the job is sent after, so a worker that dies in between leaves a page without a job.
     * `job_sent_at` stays empty then, and `pages:rescue` sends it. It also does that for a step that nobody ever finished.
     */
    public function sendOn(Page $page, bool $isFirst = false): bool
    {
        $job = $this->nextJob($page, $isFirst);
        if ($job === null) {
            return false;
        }
        $this->queue->dispatch($job);
        Page::query()->whereKey($page->id)->where('status', $page->status)->where('ticket', $page->ticket)
            ->update(['job_sent_at' => now()]);

        return true;
    }

    private function nextJob(Page $page, bool $isFirst): ?ShouldQueue
    {
        return match ($page->status) {
            // A page that already has a draft is nearly done, and one that was being written has waited once: both go before
            // the new ones.
            PageStatus::Waiting => (new WriteDraft($page->id))->onQueue($isFirst || $page->drafts_written > 0 ? 'rewriting' : 'writing'),
            PageStatus::Writing => (new WriteDraft($page->id))->onQueue('rewriting'),
            PageStatus::Written, PageStatus::Checking => new CheckDraft($page->id),
            PageStatus::Approved, PageStatus::Drawing => new DrawPicture($page->id),
            PageStatus::Drawn, PageStatus::Publishing => new PublishPage($page->id),
            default => null,
        };
    }
}
