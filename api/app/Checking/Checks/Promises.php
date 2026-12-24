<?php

namespace App\Checking\Checks;

use App\Checking\Check;
use App\Checking\Proof;
use App\Checking\Spotted;

/** Claims the client can't prove. Some of them are against advertising rules. */
final class Promises implements Check
{
    private const string HARD = '/(?<!suits you )(?<!suits )(?<!works )(?<!fits you )\b(?:the )?(?:best(?! (?:to\b|of all,|outfits?|clothes|clothing|shirts?|dress(?:es)?|suits?|friends?|jeans|sheets|for you))|cheapest|lowest[\s-]prices?|fastest|cleanest|finest|most (?:affordable|trusted|reliable|popular|convenient|efficient)(?! (?:for|to) you))\b'
        .'|\b(?:no\.? ?1|number one)\b|\bguarantee(?:d|s)?\b|\baward[\s-]winning\b|\b(?:unbeatable|unmatched|unrivalled|unrivaled)\b'
        .'|\b(?:the )?(?:biggest|largest) (?:laundry|laundromat|chain|choice|selection)\b|\btrusted by\b|\btop[\s-]rated\b|\bnever (?:have to )?(?:wait|queue)\b|\bno (?:queues?|waiting)\b(?! (?:area|room))|\bkills? (?:\w+ )?(?:germs|bacteria)\b'
        .'|\bgerm[\s-]free\b|\bsaniti[sz](?:e|es|ed|ing)\b|\bhygienic(?:ally)?\b|\beco[\s-]friendly\b|\balways available\b|\bspotless(?:ly)?\b'
        .'|\bthe only (?:laundry|laundromat|shop)\b|\b(?:oldest|newest|busiest) (?:laundry|laundromat|shop)\b|\b(?:family|locally)[\s-](?:run|owned)\b|\bfavou?rite (?:laundry|laundromat)\b/i';

    private const string SOFT = '/\bstate[\s-]of[\s-]the[\s-]art\b|\bhigh[\s-](?:quality|efficiency|performance|capacity)\b|\bpremium\b|\bperfect(?:ly)?\b'
        .'|\bworld[\s-]class\b|\b(?:super |very )?affordable\b|\bwell[\s-]maintained\b|\bmodern\b|\bpowerful\b|\bprofessional(?:ly)?\b|\bfresh(?:ly)? and clean\b'
        .'|\bclean(?=,? (?:and |modern|friendly|cos|coz|comfortable|safe|bright|space|shop|place|environment|experience))|\bco[sz]y\b|\bhigh[\s-](?:speed|powered|end)\b'
        .'|\bheavy[\s-]duty\b|\bspeciali[sz]ed\b|\bexpert(?:ly|s)?\b|\breliable\b|\befficient(?:ly)?\b|\bcomfortabl[ey]\b|\bfriendly\b(?! (?:cat|shop cat|resident|feline))|\bconvenien(?:t|tly|ce)\b|\bquality\b/i';

    public function look(Proof $proof): iterable
    {
        foreach ($proof->find(self::HARD) as [$field, $text, $said, $at]) {
            if (! Proof::isDenied($text, $at) || preg_match('/^(?:never|no )/i', $said) === 1) {
                yield Spotted::mistake($field, $text, $at, $said, "“{$said}” is a promise nobody can prove.");
            }
        }
        foreach ($proof->find(self::SOFT) as [$field, $text, $said, $at]) {
            yield Spotted::remark($field, $text, $at, $said, "“{$said}” is praise, not a fact.", 3);
        }
    }
}
