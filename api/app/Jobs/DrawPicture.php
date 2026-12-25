<?php

namespace App\Jobs;

use App\Ai\AiUnavailable;
use App\Desk\Desk;
use App\Enums\PageStatus;
use App\Jobs\Middleware\KeepTheJob;
use App\Jobs\Middleware\WaitForTheAi;
use App\Models\Page;
use App\Models\Photo;
use App\Pictures\Coat;
use App\Pictures\Looker;
use App\Pictures\Painter;
use App\Pictures\Picture;
use App\Pictures\UnusablePicture;
use App\Pictures\Wish;
use DateTimeInterface;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Step 3: a picture of the shop's cat. One AI makes it, another one looks at it. It is the dearest step, so it only runs for
 * pages whose text is right.
 */
final class DrawPicture implements ShouldQueue
{
    use Queueable;

    public int $timeout = 80;

    public int $maxExceptions = 3;

    /** @var list<int> */
    public array $backoff = [2, 10];

    public function __construct(public readonly int $pageId)
    {
        $this->onQueue('drawing');
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addHours(Desk::HOURS_TO_WAIT);
    }

    /** @return list<object> */
    public function middleware(): array
    {
        // A page that has its picture only passes through here, and that works without the AI, too.
        $hasOne = Photo::query()->where('page_id', $this->pageId)->whereNull('problem')->exists();

        return $hasOne ? [app(KeepTheJob::class)] : [app(WaitForTheAi::class), app(KeepTheJob::class)];
    }

    public function handle(Desk $desk, Painter $painter, Looker $looker, Filesystem $files): void
    {
        $ticket = $desk->take($this->pageId, PageStatus::Drawing);
        if ($ticket === null) {
            return;
        }

        try {
            $page = Page::query()->with(['shop:id,slug,cat_coat', 'photo'])->withCount('photos')->findOrFail($this->pageId);
            // Only the text changed since the last time: the cat is still the same.
            $new = $page->photo === null ? $this->draw($page, $painter, $looker, $files) : null;
        } catch (AiUnavailable $e) {
            $desk->putBack($ticket, $e->getMessage());
            throw $e;
        } catch (Throwable $e) {
            $desk->putBack($ticket, GaveUp::because($e));
            throw $e;
        }

        $desk->handIn($ticket, function (Page $live) use ($new, $ticket): void {
            if ($new === null) {
                $live->moveTo(PageStatus::Drawn);

                return;
            }
            $live->photos()->save($new);
            $enough = $new->problem === null || $new->number >= config('desk.pictures.max_tries');
            $live->moveTo($enough ? PageStatus::Drawn : PageStatus::Approved);
            $live->note($new->problem === null ? 'drawn' : ($enough ? 'no-picture' : 'draw-again'), $ticket->worker, ['picture' => $new->number, 'why' => $new->problem]);
        });
    }

    /** Without a picture the page still goes online, with the drawn cat from the logo. */
    public function failed(?Throwable $why): void
    {
        $desk = app(Desk::class);
        if ($desk->sendAgain($this->pageId, PageStatus::Drawing, $why)) {
            return;
        }
        $ticket = $desk->take($this->pageId, PageStatus::Drawing);
        if ($ticket !== null) {
            $desk->handIn($ticket, function (Page $live) use ($ticket, $why): void {
                $live->moveTo(PageStatus::Drawn);
                $live->note('no-picture', $ticket->worker, ['why' => GaveUp::because($why)]);
            });
        }
    }

    /** Asks both AIs, and doesn't save the answer yet. */
    private function draw(Page $page, Painter $painter, Looker $looker, Filesystem $files): Photo
    {
        $number = (int) $page->photos_count + 1;
        $coat = Coat::from($page->shop->cat_coat);
        $wish = Wish::forShop($page->shop->id, $coat, $number);
        $about = "{$page->shop->slug}/cat/{$number}";
        $picture = $seen = $file = null;
        try {
            $picture = $painter->paint($about, $wish);
            $seen = $looker->look("{$about}/look", $picture);
            $problem = $seen->problem($coat);
            // The file first: a row without its file would be a broken picture on the website.
            $file = $problem === null ? $this->keep($files, $picture, $page->shop->slug) : null;
        } catch (UnusablePicture $e) {
            $problem = $e->getMessage();
        }

        return new Photo([
            'number' => $number, 'file' => $file, 'made_by' => $picture->model ?? 'none', 'wish' => $wish,
            'seen' => $seen?->toArray(), 'problem' => $problem, 'took_ms' => $picture->tookMs ?? 0,
        ]);
    }

    private function keep(Filesystem $files, Picture $picture, string $slug): string
    {
        $name = $picture->fileName($slug);
        $files->put("photos/{$name}", $picture->bytes);

        return $name;
    }
}
