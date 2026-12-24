<?php

namespace App\Checking\Checks;

use App\Checking\Check;
use App\Checking\Proof;
use App\Checking\Spotted;

/** What the shop's manager wrote is the one thing the other pages don't have. Without it a page is right, but forgettable. */
final class OwnLine implements Check
{
    public function look(Proof $proof): iterable
    {
        if ($proof->sheet->more === null) {
            return;
        }
        $copy = $proof->copy;
        if (count($proof->ownWords("{$copy->headline} {$copy->intro} {$copy->description}")) < 2) {
            yield Spotted::remark('intro', $copy->intro, 0, $copy->intro, 'The opening leaves out what the shop’s manager wrote.', 10);
        }
    }
}
