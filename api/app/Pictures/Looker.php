<?php

namespace App\Pictures;

use App\Ai\AiUnavailable;

/** Says what is in a picture, without knowing what should be in it. */
interface Looker
{
    /** @throws AiUnavailable|UnusablePicture */
    public function look(string $about, Picture $picture): Seen;
}
