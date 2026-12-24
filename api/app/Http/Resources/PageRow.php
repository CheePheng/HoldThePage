<?php

namespace App\Http\Resources;

use App\Models\Page;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A page in a list.
 *
 * @mixin Page
 */
class PageRow extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->shop->slug,
            'name' => $this->shop->name,
            'town' => $this->shop->town,
            'status' => $this->status,
            'since' => $this->status_at->getTimestampMs(),
            'ticket' => $this->ticket,
            'worker' => $this->worker,
            'drafts' => $this->drafts_written,
            'score' => $this->score,
            'why' => $this->held_because,
            'revision' => $this->revision,
            'photo' => $this->photo?->file,
        ];
    }
}
