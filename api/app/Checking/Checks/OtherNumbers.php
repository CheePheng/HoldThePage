<?php

namespace App\Checking\Checks;

use App\Checking\Check;
use App\Checking\NumberKind;
use App\Checking\Proof;
use App\Checking\Spotted;

/** Numbers of no known kind ("since 2012", "98% of customers"). If the fact sheet doesn't have them, nobody can stand by them. */
final class OtherNumbers implements Check
{
    public function look(Proof $proof): iterable
    {
        preg_match_all('/\d+/', $proof->sheet->toText(), $known);

        foreach ($proof->each(NumberKind::Percent) as [$field, $text, $number]) {
            yield Spotted::mistake($field, $text, $number->at, $number->text, "“{$number->text}” isn’t on the fact sheet.");
        }
        foreach ($proof->each(NumberKind::Other) as [$field, $text, $number]) {
            if (! in_array($number->text, $known[0], true)) {
                yield Spotted::mistake($field, $text, $number->at, $number->text, "The number {$number->text} isn’t on the fact sheet.");
            }
        }
    }
}
