<?php

namespace App\Jobs;

use App\Ai\AiUnavailable;
use App\Desk\Desk;
use App\Enums\PageStatus;
use App\Jobs\Middleware\WaitForTheAi;
use App\Models\Page;
use App\Writing\Brief;
use App\Writing\FactSheet;
use App\Writing\UnreadableAnswer;
use App\Writing\Writer;
use App\Writing\WrittenDraft;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Queue\MaxAttemptsExceededException;
use Throwable;

/** Step 1: ask the AI for a draft. It takes seconds, so this is where a worker is most likely to die or be overtaken. */
final class WriteDraft implements ShouldQueue
{
    use Queueable;

    /** Must stay below the queue's retry_after, or a slow worker and its replacement would write at the same time. */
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
        return now()->addHours(12);
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [app(WaitForTheAi::class)];
    }

    public function handle(Desk $desk, Writer $writer): void
    {
        if ($this->attempts() > config('desk.give_up_after')) {
            $desk->hold($this->pageId, "Stopped after {$this->attempts()} tries");

            return;
        }

        $ticket = $desk->take($this->pageId, PageStatus::Writing);
        if ($ticket === null) {
            return;
        }

        try {
            $written = $writer->write($this->brief());
        } catch (AiUnavailable $e) {
            $desk->putBack($ticket, $e->getMessage());
            throw $e;
        } catch (UnreadableAnswer $e) {
            $desk->handIn($ticket, fn (Page $page) => $this->saveNothing($page, $e->getMessage()));

            return;
        }

        $desk->handIn($ticket, fn (Page $page) => $this->save($page, $written));
    }

    public function failed(?Throwable $why): void
    {
        app(Desk::class)->hold($this->pageId, match (true) {
            $why instanceof RequestException => "The AI refused the request (error {$why->response->status()})",
            $why instanceof MaxAttemptsExceededException => 'The AI never answered',
            default => 'Something broke while it was being written. The log says what',
        });
    }

    private function brief(): Brief
    {
        $page = Page::query()
            ->with(['prompt', 'latestDraft.findings', 'shop' => ['client', 'washers', 'services']])
            ->findOrFail($this->pageId);
        $last = $page->latestDraft;
        $mistakes = $last === null ? [] : array_values($last->findings->pluck('message')->all());
        // "muar/v3/2" corrects a draft, and "muar/v3/2/new" is another version that a person asked for.
        $another = $last !== null && $mistakes === [] ? '/new' : '';

        return new Brief(
            key: "{$page->shop->slug}/v{$page->prompt->version}/".($page->drafts_written + 1).$another,
            prompt: $page->prompt->body,
            sheet: FactSheet::of($page->shop),
            lastDraft: $last?->pageCopy(),
            mistakes: $mistakes,
        );
    }

    private function save(Page $page, WrittenDraft $written): void
    {
        $number = $page->drafts_written + 1;
        $page->drafts()->create([
            'number' => $number,
            'prompt_id' => $page->prompt_id,
            'written_by' => $written->model,
            'copy' => $written->copy->jsonSerialize(),
            'tokens_in' => $written->tokensIn,
            'tokens_out' => $written->tokensOut,
            'took_ms' => $written->tookMs,
        ]);
        $page->moveTo(PageStatus::Written)->fill(['drafts_written' => $number]);
        $page->note('written', app(Desk::class)->worker, ['draft' => $number, 'took_ms' => $written->tookMs]);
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
