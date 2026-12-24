<?php

namespace App\Writing;

use App\Ai\AiUnavailable;

interface Writer
{
    /**
     * @throws AiUnavailable when it is worth trying again later
     * @throws UnreadableAnswer when the answer isn't a page
     */
    public function write(Brief $brief): WrittenDraft;
}
