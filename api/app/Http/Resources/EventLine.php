<?php

namespace App\Http\Resources;

use App\Models\PageEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PageEvent */
final class EventLine extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'page' => $this->page_id,
            'what' => $this->what,
            'who' => $this->who,
            'ticket' => $this->ticket,
            'detail' => (object) ($this->detail ?? []),
            'at' => $this->created_at->getTimestampMs(),
        ];
    }
}
