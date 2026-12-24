<?php

namespace App\Desk;

use App\Enums\PageStatus;
use App\Models\Draft;
use App\Models\Finding;
use App\Models\Page;
use App\Models\Shop;
use App\Models\User;
use App\Writing\FactSheet;
use App\Writing\Gap;
use App\Writing\PageCopy;

/** What a person can do with a page that was held back. */
final readonly class Editor
{
    public function __construct(private Desk $desk) {}

    /** Puts the fact sheet's value where the draft has a wrong one, and has the page checked again. */
    public function correct(int $pageId, int $ticketSeen, User $user): Page
    {
        return $this->desk->decide($pageId, $ticketSeen, function (Page $page) use ($user): void {
            $draft = $this->draftOf($page);
            $copy = $draft->pageCopy();
            // From the back to the front, so that a correction doesn't move the ones before it.
            $fixes = $draft->findings()->whereNotNull('should_be')->get()->sortByDesc('at');
            foreach ($fixes as $fix) {
                /** @var Finding $fix */
                $text = $copy->fields()[$fix->field];
                $copy = $copy->with($fix->field, mb_substr($text, 0, $fix->at).$fix->should_be.mb_substr($text, $fix->at + $fix->length));
            }
            $this->saveDraft($page, $copy, $user, 'corrected', $fixes->count());
        });
    }

    public function rewrite(int $pageId, int $ticketSeen, User $user, PageCopy $copy): Page
    {
        return $this->desk->decide($pageId, $ticketSeen, fn (Page $page) => $this->saveDraft($page, $copy, $user, 'edited'));
    }

    /** Publishes a held page as it is. The reason stays in its history. */
    public function approve(int $pageId, int $ticketSeen, User $user, string $reason): Page
    {
        return $this->desk->decide($pageId, $ticketSeen, function (Page $page) use ($user, $reason): void {
            $this->draftOf($page);
            // The website shows the fact sheet's prices and phone number beside the text.
            $gap = $this->gapsOf($page)[0] ?? null;
            if ($gap !== null) {
                throw new OutOfTurn($gap->why);
            }
            $page->moveTo(PageStatus::Approved);
            $page->note('approved', $user->name, ['why' => $reason]);
        });
    }

    /** Writes down what the client answered about a missing fact. Then the AI may start, or the check if there is a text already. */
    public function fillIn(int $pageId, int $ticketSeen, User $user, string $fact, string|int $value): Page
    {
        return $this->desk->decide($pageId, $ticketSeen, function (Page $page) use ($user, $fact, $value): void {
            if (! in_array($fact, array_column($this->gapsOf($page), 'fact'), true)) {
                throw new OutOfTurn('That isn’t missing on the fact sheet.');
            }
            $shop = Shop::query()->findOrFail($page->shop_id);
            if ($fact === 'phone') {
                $shop->update(['phone' => $value]);
                $what = "the phone number is {$value}";
            } else {
                $kg = (int) substr($fact, strlen('price-'));
                $shop->washers()->where('kg', $kg)->update(['price_sen' => $value]);
                $what = "a {$kg} kg load costs ".FactSheet::money((int) $value);
            }
            $isWritten = $page->latestDraft()->exists();
            $page->moveTo($isWritten ? PageStatus::Written : PageStatus::Waiting)->fill(['held_because' => null]);
            $page->note('filled-in', $user->name, ['why' => $what]);
        });
    }

    /** Has the AI write the page once more. */
    public function sendBack(int $pageId, int $ticketSeen, User $user): Page
    {
        return $this->desk->decide($pageId, $ticketSeen, function (Page $page) use ($user): void {
            $page->moveTo(PageStatus::Waiting)->fill(['held_because' => null]);
            $page->note('queued', $user->name);
        });
    }

    /** @return list<Gap> */
    private function gapsOf(Page $page): array
    {
        return FactSheet::of(Shop::query()->with(['client', 'washers', 'services'])->findOrFail($page->shop_id))->gaps();
    }

    private function draftOf(Page $page): Draft
    {
        return $page->latestDraft()->first() ?? throw new OutOfTurn('This page has no draft yet.');
    }

    private function saveDraft(Page $page, PageCopy $copy, User $user, string $what, ?int $changes = null): void
    {
        $number = (int) $page->drafts()->max('number') + 1;
        $page->drafts()->create(['number' => $number, 'prompt_id' => null, 'written_by' => $user->name, 'copy' => $copy->jsonSerialize()]);
        $page->moveTo(PageStatus::Written)->fill(['drafts_written' => $number, 'held_because' => null]);
        $page->note($what, $user->name, ['draft' => $number, 'changes' => $changes]);
    }
}
