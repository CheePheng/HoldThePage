<?php

namespace App\Checking\Checks;

use App\Checking\Check;
use App\Checking\Proof;
use App\Checking\Spotted;
use App\Writing\FactSheet;

/** The other half of Offers: something the shop has, and the page says it doesn't. That customer goes somewhere else. */
final class Denied implements Check
{
    /** "no Wi-Fi", "don’t take cards or e-wallets", "but not cards". Never "no charge for parking" or "if you don’t have coins". */
    private const string NO = '(?:\b(?:no|without|but not)|\b(?:do|does|can|could|will)(?:n[’\']t| not|not)(?: (?:have|offer|take|accept|provide|do|pay (?:by|with)|use|get))?)'
        .'(?: (?:any|our|a|an|the|free|your|other))*(?: [\w-]+(?:, [\w-]+)* (?:or|nor))? ';

    private const string NOT_THERE = ' (?:is|are)(?:n[’\']t| not| never) (?:available|offered|accepted|taken|provided|possible|there)\b';

    /** Coins work in every shop. */
    private const string NO_COINS = '/\b(?:no|(?:do|does|can|will)(?:n[’\']t| not|not) (?:take|accept|use)) coins\b(?! (?:needed|required|left|at hand|on you|with you|in (?:your|the)))|\b(?:fully|completely|100%) cashless\b|\bcashless (?:only|shop)\b'
        .'|\b(?:cards?|e-?wallets?) only\b|\bonly (?:takes? |accepts? )?(?:cards?|e-?wallets?)\b/i';

    public function look(Proof $proof): iterable
    {
        $sheet = $proof->sheet;
        $things = $this->things($sheet);

        foreach ($things as $what => [$has, $pattern]) {
            if (! $has) {
                continue;
            }
            $thing = Offers::inner($pattern);
            foreach ($proof->find('/'.self::NO."(?:{$thing})(?! (?:fees?|charges?|costs?|meters?|tickets?|problems?|worr|passwords?|boards?))|(?:{$thing})".self::NOT_THERE.'/iu') as [$field, $text, $said, $at]) {
                yield Spotted::mistake($field, $text, $at, $said, "The page says “{$said}”. This shop has {$what}.");
            }
        }

        $more = array_keys(array_filter(['cards' => $sheet->cards, 'e-wallets' => $sheet->ewallet]));
        if ($more !== []) {
            yield from $this->only($proof, '/\bcoins? only\b|\b(?:only|just) (?:(?:takes?|accepts?|with|by|use) )?coins?\b(?! (?:and|or|but)\b)|\bcash only\b|\bonly (?:takes? |accepts? )?cash\b/i', 'This shop also takes '.implode(' and ', $more).'.');
        }
        yield from $this->only($proof, self::NO_COINS, 'This shop takes coins'.($more === [] ? '.' : ' as well.'));
        if ($sheet->services !== []) {
            yield from $this->only($proof, '/\bself[\s-]service only\b|\b(?:only|purely|entirely|strictly) self[\s-]service\b|\b(?:no|not provide any|n[’\']t (?:have|offer|provide) any) (?:extra |other |drop-off )?services\b/iu',
                'This shop also has '.strtolower(implode(', ', array_column($sheet->services, 'name'))).'.');
        }

        yield from $this->answers($proof, $things);
    }

    /** @return iterable<Spotted> */
    private function only(Proof $proof, string $pattern, string $but): iterable
    {
        foreach ($proof->find($pattern) as [$field, $text, $said, $at]) {
            // "not only coins"
            if (preg_match('/\bnot $/i', substr($text, 0, $at)) !== 1) {
                yield Spotted::mistake($field, $text, $at, $said, "The page says “{$said}”. {$but}");
            }
        }
    }

    /**
     * A plain "Yes" or "No" that doesn't fit its question.
     *
     * @param  array<string, array{bool, string}>  $things
     * @return iterable<Spotted>
     */
    private function answers(Proof $proof, array $things): iterable
    {
        if ($proof->sheet->openAllDay()) {
            $things['its doors open at night'] = [true, '/\bopen\b.*\b(?:at night|all night|overnight|24 hours)\b/i'];
        }
        foreach ($proof->copy->questions as $i => ['question' => $question, 'answer' => $answer]) {
            if (preg_match('/^(?:(?:is|are) (?:there|you|the shop)|do you|does (?:it|(?:the|this) (?:shop|laundry))|can (?:i|you|we)|could (?:i|you)|will you|may i)\b/i', $question) !== 1
                || preg_match('/\b(?:pay for|cost|charge|fee|extra|only|need|have to|must)\b/i', $question) === 1 || preg_match('/^(yes|no)\b/i', $answer, $word) !== 1) {
                continue;
            }
            $asked = array_filter($things, fn (array $thing) => preg_match($thing[1], $question) === 1);
            // Two things in one question have no single answer, and an answer that names the thing is read by the other checks.
            if (count($asked) !== 1 || preg_match(reset($asked)[1], $answer) === 1) {
                continue;
            }
            [$has] = reset($asked);
            if ($has !== (strtolower($word[1]) === 'yes')) {
                yield Spotted::mistake("questions.{$i}.answer", $answer, 0, $word[1], "The answer is “{$word[1]}”, but this shop ".($has ? 'has ' : 'doesn’t have ').key($asked).'.');
            }
        }
    }

    /** @return array<string, array{bool, string}> what a shop may have, whether this one does, and how a page would say it */
    private function things(FactSheet $sheet): array
    {
        $things = [];
        foreach (Offers::SERVICES as $slug => $pattern) {
            $things[strtolower($sheet->services[$slug]['name'] ?? str_replace('-', ' ', $slug))] = [isset($sheet->services[$slug]), $pattern];
        }

        return [
            ...$things,
            'Wi-Fi' => [$sheet->wifi, Offers::WIFI],
            ($sheet->parkingBays > 0 ? "{$sheet->parkingBays} parking bays" : 'parking') => [$sheet->parkingBays > 0, Offers::PARKING],
            'card payment' => [$sheet->cards, Offers::CARDS],
            'e-wallet payment' => [$sheet->ewallet, Offers::WALLETS],
        ];
    }
}
