<?php

namespace App\Checking\Checks;

use App\Checking\Check;
use App\Checking\Proof;
use App\Checking\Spotted;

/** Phrases that tell a reader a machine wrote this, and sentences nobody finishes. */
final class Wording implements Check
{
    private const string STOCK = '/\bnestled\b|\blook no further\b|\bhustle and bustle\b|\bin the heart of\b|\bbustling\b|\bgame[\s-]changer\b|\bsay goodbye to\b'
        .'|\bhassle[\s-]free\b|\bone[\s-]stop\b|\belevate\b|\bseamless(?:ly)?\b|\bwe[’\']ve got you covered\b|\ba breeze\b|\bwhether you(?:[’\']re| are)\b'
        .'|\bconveniently located\b|\btake the stress out\b|\bstress[\s-]free\b|\bhas never been easier\b|\bjust a stone[’\']s throw\b|\byour go-to\b|\bin no time\b/iu';

    public function look(Proof $proof): iterable
    {
        foreach ($proof->find(self::STOCK) as [$field, $text, $said, $at]) {
            yield Spotted::remark($field, $text, $at, $said, "“{$said}” is a stock phrase.", 4);
        }
        foreach ($proof->copy->fields() as $field => $text) {
            foreach (preg_split('/(?<=[.!?])\s+/u', $text) ?: [] as $sentence) {
                $words = str_word_count($sentence);
                if ($words > 32) {
                    yield Spotted::remark($field, $text, (int) strpos($text, $sentence), $sentence, "One sentence has {$words} words.", 4);
                }
            }
        }
    }
}
