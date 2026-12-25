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
        $opening = "{$copy->headline} {$copy->intro} {$copy->description}";
        // Two of its words, whatever their ending. A line that has only one ("Senja means dusk") has said it with that one.
        $enough = min(2, count($proof->ownWords($proof->sheet->more)));
        if (count($proof->ownWords($opening)) < $enough && ! $this->quotes($opening, $proof->sheet->more)) {
            yield Spotted::remark('intro', $copy->intro, 0, $copy->intro, 'The opening leaves out what the shop’s manager wrote.', 10);
        }
    }

    /** Whether four words in a row are the manager's: "has never run, not even for dinner". */
    private function quotes(string $opening, string $line): bool
    {
        [$said, $written] = array_map(fn (string $text) => preg_split('/[^\p{L}\p{N}’]+/u', mb_strtolower($text), flags: PREG_SPLIT_NO_EMPTY) ?: [], [$opening, $line]);
        $said = ' '.implode(' ', $said).' ';

        return array_any(array_keys($written), fn (int $from) => $from + 4 <= count($written)
            && str_contains($said, ' '.implode(' ', array_slice($written, $from, 4)).' '));
    }
}
