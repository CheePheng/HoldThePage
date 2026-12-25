<?php

namespace App\Http\Controllers;

use App\Enums\PageStatus;
use App\Http\Resources\PageRow;
use App\Http\Resources\WholePage;
use App\Publishing\PageTemplate;
use App\Repositories\PageRepository;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Pagination\Cursor;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class PageController extends Controller
{
    public function index(Request $request, PageRepository $pages): AnonymousResourceCollection
    {
        $request->validate([
            'status' => ['required', Rule::enum(PageStatus::class)],
            'per_page' => ['integer', 'between:1,100'],
            'cursor' => ['nullable', $this->isFromAnAnswer(...)],
        ]);

        return PageRow::collection($pages->inStatus($request->enum('status', PageStatus::class) ?? PageStatus::Held, $request->integer('per_page', 50)));
    }

    public function show(int $page, PageRepository $pages): WholePage
    {
        return new WholePage($pages->whole($page));
    }

    /** The page as it would look online. */
    public function preview(int $page, PageRepository $pages, PageTemplate $template): JsonResponse
    {
        $whole = $pages->whole($page);
        abort_if($whole->drafts->isEmpty(), 404, 'Nothing is written yet.');

        return response()->json(['html' => $template->render($whole->setRelation('latestDraft', $whole->drafts->last()))]);
    }

    /** A cursor says after which page the list goes on. A made-up one ends in an error, or in a list that begins anywhere. */
    private function isFromAnAnswer(string $name, mixed $cursor, Closure $refuse): void
    {
        $page = is_string($cursor) ? Cursor::fromEncoded($cursor)?->toArray() : null;
        $rules = ['status_at' => ['required', 'date_format:Y-m-d H:i:s.v'], 'id' => ['required', 'integer']];
        if ($page === null || Validator::make($page, $rules)->fails()) {
            $refuse('Take the cursor from the answer before, as it is.');
        }
    }
}
