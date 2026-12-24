<?php

namespace App\Http\Controllers;

use App\Enums\PageStatus;
use App\Http\Resources\PageRow;
use App\Http\Resources\WholePage;
use App\Publishing\PageTemplate;
use App\Repositories\PageRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

final class PageController extends Controller
{
    public function index(Request $request, PageRepository $pages): AnonymousResourceCollection
    {
        $request->validate(['status' => ['required', Rule::enum(PageStatus::class)], 'per_page' => ['integer', 'between:1,100']]);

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
}
