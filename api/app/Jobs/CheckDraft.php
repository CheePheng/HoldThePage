<?php

namespace App\Jobs;

use App\Checking\Checker;
use App\Checking\Lookalikes;
use App\Checking\Proof;
use App\Checking\Verdict;
use App\Desk\Desk;
use App\Enums\PageStatus;
use App\Jobs\Middleware\KeepTheJob;
use App\Models\Draft;
use App\Models\Page;
use App\Writing\FactSheet;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Step 2: compare the draft with the fact sheet. Good pages go on, the rest go back to the AI or to a person. */
final class CheckDraft implements ShouldQueue
{
    use Queueable;

    /** Workers may die here, too, so there are more tries than a bug of our own gets. */
    public int $tries = 10;

    public int $maxExceptions = 3;

    /** @var list<int> seconds between those tries */
    public array $backoff = [2, 10];

    public int $timeout = 30;

    public function __construct(public readonly int $pageId)
    {
        $this->onQueue('checking');
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [app(KeepTheJob::class)];
    }

    public function handle(Desk $desk, Checker $checker, Lookalikes $lookalikes): void
    {
        $ticket = $desk->take($this->pageId, PageStatus::Checking);
        if ($ticket === null) {
            return;
        }

        try {
            $page = Page::query()->with(['latestDraft', 'shop' => ['client', 'washers', 'services']])->findOrFail($this->pageId);
            /** @var Draft $draft a page only gets here with a draft */
            $draft = $page->latestDraft;
            $sheet = FactSheet::of($page->shop);
            $proof = new Proof($draft->pageCopy(), $sheet, $page->id);
            // Before the check: of two pages that read alike and are checked in the same moment, one has to see the other.
            $desk->whileNewest($ticket, fn () => $lookalikes->remember($proof));
            $verdict = $checker->check($proof);
        } catch (Throwable $e) {
            $desk->putBack($ticket, GaveUp::because($e));
            throw $e;
        }

        // Whoever wrote it: without this fact it can't be right.
        $missing = ($sheet->gaps()[0] ?? null)?->why;
        $desk->handIn($ticket, function (Page $page) use ($draft, $verdict, $missing, $ticket): void {
            // A text is checked again when the client's answer about a missing fact is in. Without old marks nothing is deleted:
            // in MySQL that would lock the gap where other workers save theirs.
            if ($draft->score !== null) {
                $draft->findings()->delete();
            }
            $draft->update(['score' => $verdict->score]);
            $draft->findings()->createMany($verdict->rows());

            $next = $missing === null ? $this->decide($page, $draft, $verdict) : PageStatus::Held;
            $why = $next === PageStatus::Approved ? null : $missing ?? $verdict->summary();
            $page->moveTo($next)->fill(['score' => $verdict->score, 'held_because' => $next === PageStatus::Held ? $why : null]);
            // Whoever opened the page during the check hasn't seen these marks and can't decide about it yet.
            if ($next === PageStatus::Held) {
                $page->ticket++;
            }
            $page->note(match ($next) {
                PageStatus::Approved => 'passed',
                PageStatus::Waiting => 'sent-back',
                default => 'held',
            }, $ticket->worker, ['score' => $verdict->score, 'mistakes' => count($verdict->mistakes()), 'why' => $why]);
        });
    }

    public function failed(): void
    {
        app(Desk::class)->hold($this->pageId, PageStatus::Checking, 'The check itself failed');
    }

    private function decide(Page $page, Draft $draft, Verdict $verdict): PageStatus
    {
        if ($verdict->passes()) {
            return PageStatus::Approved;
        }
        // A draft that a person edited goes back to a person, not to the AI.
        $aiMayTryAgain = $draft->prompt_id !== null && $page->drafts_written < config('desk.max_drafts');

        return $aiMayTryAgain ? PageStatus::Waiting : PageStatus::Held;
    }
}
