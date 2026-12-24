<?php

namespace App\Http\Controllers;

use App\Desk\Editor;
use App\Http\Requests\ApprovalRequest;
use App\Http\Requests\CopyRequest;
use App\Http\Requests\DecisionRequest;
use App\Http\Requests\FactRequest;
use App\Http\Resources\PageRow;
use App\Models\Page;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;

/** What a person can do with a held page. */
final class DecisionController extends Controller
{
    public function __construct(private readonly Editor $editor) {}

    public function correct(DecisionRequest $request, int $page, #[CurrentUser] User $user): PageRow
    {
        $this->authorize('edit', Page::class);

        return $this->row($this->editor->correct($page, $request->ticket(), $user));
    }

    public function rewrite(CopyRequest $request, int $page, #[CurrentUser] User $user): PageRow
    {
        $this->authorize('edit', Page::class);

        return $this->row($this->editor->rewrite($page, $request->ticket(), $user, $request->pageCopy()));
    }

    public function fillIn(FactRequest $request, int $page, #[CurrentUser] User $user): PageRow
    {
        $this->authorize('edit', Page::class);

        return $this->row($this->editor->fillIn($page, $request->ticket(), $user, $request->fact(), $request->value()));
    }

    public function sendBack(DecisionRequest $request, int $page, #[CurrentUser] User $user): PageRow
    {
        $this->authorize('edit', Page::class);

        return $this->row($this->editor->sendBack($page, $request->ticket(), $user));
    }

    public function approve(ApprovalRequest $request, int $page, #[CurrentUser] User $user): PageRow
    {
        $this->authorize('publish', Page::class);

        return $this->row($this->editor->approve($page, $request->ticket(), $user, $request->string('reason')->value()));
    }

    private function row(Page $page): PageRow
    {
        return new PageRow($page->load(['shop:id,name,town,slug', 'photo:id,page_id,file']));
    }
}
