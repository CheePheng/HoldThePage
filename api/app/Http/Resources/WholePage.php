<?php

namespace App\Http\Resources;

use App\Models\Draft;
use App\Models\Finding;
use App\Models\Photo;
use App\Models\Publication;
use App\Writing\FactSheet;
use Illuminate\Http\Request;

/** A page with its facts, every draft, what the checks found, and its history. */
final class WholePage extends PageRow
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $sheet = FactSheet::of($this->shop);

        return [
            ...parent::toArray($request),
            'prompt' => ['version' => $this->prompt->version, 'label' => $this->prompt->label],
            'facts' => $sheet->lines(),
            'gaps' => $sheet->gaps(),
            'mail' => $sheet->gaps() === [] ? null : $this->shop->client_note,
            'versions' => $this->drafts->map(fn (Draft $draft) => [
                'number' => $draft->number,
                'by' => $draft->written_by,
                'byAi' => $draft->prompt_id !== null,
                'copy' => $draft->copy,
                'score' => $draft->score,
                'tookMs' => $draft->took_ms,
                'tokens' => $draft->tokens_in + $draft->tokens_out,
                'findings' => $draft->findings->map(fn (Finding $finding) => [
                    'id' => $finding->id,
                    'check' => $finding->check,
                    'level' => $finding->level,
                    'field' => $finding->field,
                    'at' => $finding->at,
                    'length' => $finding->length,
                    'said' => $finding->said,
                    'shouldBe' => $finding->should_be,
                    'message' => $finding->message,
                ]),
            ]),
            'photos' => $this->photos->map(fn (Photo $photo) => [
                'number' => $photo->number, 'file' => $photo->file, 'by' => $photo->made_by, 'wish' => $photo->wish, 'seen' => $photo->seen,
                'problem' => $photo->problem, 'tookMs' => $photo->took_ms,
            ]),
            'publications' => $this->publications->map(fn (Publication $one) => [
                'revision' => $one->revision, 'url' => $one->url, 'at' => $one->published_at->getTimestampMs(),
            ]),
            'events' => EventLine::collection($this->events),
        ];
    }
}
