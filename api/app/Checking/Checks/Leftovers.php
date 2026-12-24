<?php

namespace App\Checking\Checks;

use App\Checking\Check;
use App\Checking\Proof;
use App\Checking\Spotted;

/** Traces of the machine: placeholders, code, and the AI talking about its own task. */
final class Leftovers implements Check
{
    private const string PATTERN = '/\[[^\]]{2,40}\]|\{\{?[^}]{1,40}\}\}?|<\/?[a-z][^>]{0,80}>|\*\*|__|(?<!\w)#{1,4} |https?:\/\/\S+|\b(?:lorem ipsum|as an ai|language model|fact sheet|placeholder|insert (?:the|your))\b/i';

    public function look(Proof $proof): iterable
    {
        foreach ($proof->find(self::PATTERN) as [$field, $text, $said, $at]) {
            yield Spotted::mistake($field, $text, $at, $said, "“{$said}” is left over from the machine.");
        }
    }
}
