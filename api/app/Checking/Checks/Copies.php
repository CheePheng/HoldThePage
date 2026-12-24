<?php

namespace App\Checking\Checks;

use App\Checking\Check;
use App\Checking\Lookalikes;
use App\Checking\Proof;
use App\Checking\Spotted;

/** Google ignores pages that are the same page with another town in it, and so do readers. */
final readonly class Copies implements Check
{
    public function __construct(private Lookalikes $lookalikes, private float $limit) {}

    public function look(Proof $proof): iterable
    {
        $closest = $this->lookalikes->closest($proof);
        if ($closest !== null && $closest['alike'] >= $this->limit) {
            $percent = (int) round($closest['alike'] * 100);
            yield Spotted::mistake('intro', $proof->copy->intro, 0, $proof->copy->intro,
                "{$percent}% of this page is word for word the page for {$closest['name']}.");
        }
    }
}
