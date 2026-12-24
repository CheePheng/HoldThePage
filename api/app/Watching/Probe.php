<?php

namespace App\Watching;

/** One way to look at a website. A probe never throws because of the website: that is what it is here to find. */
interface Probe
{
    public function look(Site $site): Look;
}
