<?php

namespace App\Jobs;

use App\Ai\AiUnavailable;
use App\Desk\Desk;
use App\Enums\PageStatus;
use App\Jobs\Middleware\KeepTheJob;
use App\Jobs\Middleware\WaitForTheAi;
use App\Models\Page;
use App\Writing\Brief;
use App\Writing\FactSheet;
use App\Writing\Gap;
use App\Writing\UnreadableAnswer;
use App\Writing\Writer;
use App\Writing\WrittenDraft;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Step 1: ask the AI for a draft. It takes seconds, so this is where a worker is most likely to die or be overtaken. */
final class WriteDraft implements ShouldQueue
{
    use Queueable;

    /** Must stay some seconds below the queue's retry_after, or a slow worker and its replacement would write at the same time. */
    public int $timeout = 60;

    /** Without the AI a page waits for hours, but an error in our own code won't go away by trying again. */
    public int $maxExceptions = 3;

    /** @var list<int> seconds between those tries */
    public array $backoff = [2, 10];

    public function __construct(public readonly int $pageId)
    {
        $this->onQueue('writing');
    }

    /** An hour without the AI must not lose pages, so time counts here and not the number of tries. */
    public function retryUntil(): DateTimeInterface
    {
        return now()->addHours(Desk::HOURS_TO_WAIT);
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [app(WaitForTheAi::class), app(KeepTheJob::class)];
    }

    public function handle(Desk $desk, Writer $writer): void
    {
        $ticket = $desk->take($this->pageId, PageStatus::Writing);
        if ($ticket === null) {
            return;
        }

        try {
            $page = Page::query()
                ->with(['prompt', 'latestDraft.findings', 'shop' => ['client', 'washers', 'services']])
                ->findOrFail($this->pageId);
            $promptId = $page->prompt_id;
            $sheet = FactSheet::of($page->shop);
            $result = $sheet->gaps()[0] ?? $writer->write($this->brief($page, $sheet));
        } catch (AiUnavailable $e) {
            $desk->putBack($ticket, $e->getMessage());
            throw $e;
        } catch (UnreadableAnswer $e) {
            $desk->handIn($ticket, fn (Page $page) => $this->saveNothing($page, $e->getMessage()));

            return;
        } catch (Throwable $e) {
            $desk->putBack($ticket, GaveUp::because($e));
            throw $e;
        }

        $desk->handIn($ticket, fn (Page $page) => $result instanceof Gap ? $this->askFirst($page, $result) : $this->save($page, $result, $promptId));
    }

    public function failed(?Throwable $why): void
    {
        $desk = app(Desk::class);
        if (! $desk->sendAgain($this->pageId, PageStatus::Writing, $why)) {
            $desk->hold($this->pageId, PageStatus::Writing, GaveUp::because($why));
        }
    }

    private function brief(Page $page, FactSheet $sheet): Brief
    {
        $last = $page->latestDraft;
        $mistakes = $last === null ? [] : array_values($last->findings->pluck('message')->all());
        // "muar/v3/2" corrects a draft, and "muar/v3/2/new" is another version that a person asked for.
        $another = $last !== null && $mistakes === [] ? '/new' : '';

        return new Brief(
            key: "{$page->shop->slug}/v{$page->prompt->version}/".($page->drafts_written + 1).$another,
            prompt: $page->prompt->body,
            sheet: $sheet,
            lastDraft: $last?->pageCopy(),
            mistakes: $mistakes,
        );
    }

    /** @param int $promptId the instructions the AI got. The page may have other ones by now. */
    private function save(Page $page, WrittenDraft $written, int $promptId): void
    {
        $number = $page->drafts_written + 1;
        $page->drafts()->create([
            'number' => $number,
            'prompt_id' => $promptId,
            'written_by' => $written->model,
            'copy' => $written->copy->jsonSerialize(),
            'tokens_in' => $written->tokensIn,
            'tokens_out' => $written->tokensOut,
            'took_ms' => $written->tookMs,
        ]);
        $page->moveTo(PageStatus::Written)->fill(['drafts_written' => $number]);
        $page->note('written', app(Desk::class)->worker, ['draft' => $number, 'took_ms' => $written->tookMs]);
    }

    private function askFirst(Page $page, Gap $gap): void
    {
        $page->moveTo(PageStatus::Held)->fill(['held_because' => $gap->why]);
        $page->note('held', app(Desk::class)->worker, ['why' => $gap->why]);
    }

    private function saveNothing(Page $page, string $why): void
    {
        $page->drafts_written++;
        $enough = $page->drafts_written >= config('desk.max_drafts');
        $page->moveTo($enough ? PageStatus::Held : PageStatus::Waiting);
        $page->held_because = $enough ? 'The AI didn’t send a usable page' : null;
        $page->note($enough ? 'held' : 'unreadable', app(Desk::class)->worker, ['why' => $why]);
    }
}
