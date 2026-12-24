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

/** Step 2: compare the draft with the fact sheet. Good pages go on, the rest go back to the AI or to a person. */
final class CheckDraft implements ShouldQueue
{
    use Queueable;

    public int $tries = 10;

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

        $page = Page::query()->with(['latestDraft', 'shop' => ['client', 'washers', 'services']])->findOrFail($this->pageId);
        /** @var Draft $draft a page only gets here with a draft */
        $draft = $page->latestDraft;
        $proof = new Proof($draft->pageCopy(), FactSheet::of($page->shop), $page->id);
        $verdict = $checker->check($proof);

        $desk->handIn($ticket, function (Page $page) use ($draft, $verdict, $lookalikes, $proof, $ticket): void {
            $draft->update(['score' => $verdict->score]);
            $draft->findings()->createMany($verdict->rows());
            $lookalikes->remember($proof);

            $next = $this->decide($page, $draft, $verdict);
            $page->moveTo($next)->fill([
                'score' => $verdict->score,
                'held_because' => $next === PageStatus::Held ? $verdict->summary() : null,
            ]);
            $page->note(match ($next) {
                PageStatus::Approved => 'passed',
                PageStatus::Waiting => 'sent-back',
                default => 'held',
            }, $ticket->worker, ['score' => $verdict->score, 'mistakes' => count($verdict->mistakes()), 'why' => $verdict->passes() ? null : $verdict->summary()]);
        });
    }

    public function failed(): void
    {
        app(Desk::class)->hold($this->pageId, 'The check itself failed');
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
