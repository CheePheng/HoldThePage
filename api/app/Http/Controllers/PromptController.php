<?php

namespace App\Http\Controllers;

use App\Models\Prompt;
use Illuminate\Http\JsonResponse;

/** The instructions the AI has had so far, so that everybody at the desk can read them. */
final class PromptController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json(Prompt::query()->orderBy('version')->get(['version', 'label', 'body']));
    }
}
