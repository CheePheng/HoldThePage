<?php

namespace App\Pictures;

use App\Ai\AiUnavailable;

interface Painter
{
    /** @throws AiUnavailable|UnusablePicture */
    public function paint(string $about, string $wish): Picture;
}
