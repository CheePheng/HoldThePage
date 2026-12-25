<?php

namespace App\Jobs;

use App\Desk\Desk;
use App\Enums\PageStatus;
use App\Jobs\Middleware\KeepTheJob;
use App\Models\Page;
use App\Publishing\PageTemplate;
use App\Publishing\Press;
use App\Publishing\PressOrder;
use App\Publishing\PressUnavailable;
use App\Support\Breaker;
use DateTimeInterface;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Step 4: put the page on the website.
 *
 * The website is another system, so it can't be part of our transaction: a worker may die right after the website took the
 * page and before we wrote that down. The next worker then sends the same revision again, and the website, which knows the
 * revision, answers "already there" instead of publishing twice.
 */
final class PublishPage implements ShouldQueue
{
    use Queueable;

    /** Enough for the picture and the page, one request each. */
    public int $timeout = 50;

    public int $maxExceptions = 3;

    /** @var list<int> seconds between those tries */
    public array $backoff = [2, 10];

    public function __construct(public readonly int $pageId)
    {
        $this->onQueue('publishing');
    }

    /** The website may be down for a while, too. */
    public function retryUntil(): DateTimeInterface
    {
        return now()->addHours(Desk::HOURS_TO_WAIT);
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [app(KeepTheJob::class)];
    }

    public function handle(Desk $desk, Press $press, PageTemplate $template, Filesystem $files, Breaker $breaker): void
    {
        // Finished pages go before new ones. So when the website hangs, all workers would wait for it and nobody would write.
        $website = $breaker->of('website');
        $wait = $website->wait();
        if ($wait > 0) {
            $this->release($wait + mt_rand(0, 2));

            return;
        }
        $ticket = $desk->take($this->pageId, PageStatus::Publishing);
        if ($ticket === null) {
            $website->notAsked();

            return;
        }

        try {
            $page = Page::query()->with(['latestDraft', 'photo', 'shop' => ['client', 'washers', 'services']])->findOrFail($this->pageId);
            $photo = $page->photo?->file === null ? null : $press->upload($page->photo->file, (string) $files->get("photos/{$page->photo->file}"));
            $html = $template->render($page, $photo);
            $order = new PressOrder(slug: $page->shop->slug, revision: $desk->revisionFor($ticket, $html), html: $html);
            $receipt = $press->publish($order);
            $website->answered();
        } catch (PressUnavailable $e) {
            $website->failed();
            $desk->putBack($ticket, $e->getMessage());
            $this->release(mt_rand(2, 5) * min(12, $this->attempts()));

            return;
        } catch (Throwable $e) {
            $website->notAsked();
            $desk->putBack($ticket, GaveUp::because($e, 'The website'));
            throw $e;
        }

        $desk->handIn($ticket, function (Page $live) use ($page, $order, $receipt, $ticket): void {
            $live->publications()->create([
                'revision' => $order->revision,
                'draft_id' => $page->latestDraft?->id,
                'content_hash' => $order->hash(),
                'url' => $receipt->url,
                'published_at' => now(),
            ]);
            $live->moveTo(PageStatus::Live)->fill(['revision' => $order->revision, 'live_at' => now(), 'held_because' => null]);
            $live->note('published', $ticket->worker, ['revision' => $order->revision, 'already_there' => $receipt->alreadyThere ?: null]);
        });
    }

    public function failed(?Throwable $why): void
    {
        $desk = app(Desk::class);
        if (! $desk->sendAgain($this->pageId, PageStatus::Publishing, $why)) {
            $desk->hold($this->pageId, PageStatus::Publishing, GaveUp::because($why, 'The website'));
        }
    }
}
