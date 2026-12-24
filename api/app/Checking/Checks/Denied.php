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
    private const string NO = '(?:\b(?:no|without|but not)|\b(?:do|does|can|could|will)(?:n[’\']t| not|not)(?: (?:have|offer|take|accept|provide|do|pay (?:by|with)|use|get|read))?)'
        .'(?: (?:any|our|a|an|the|free|your|other))*(?: [\w-]+(?:, [\w-]+)* (?:or|nor))? ';

    private const string NOT_THERE = ' (?:is|are)(?:n[’\']t| not| never) (?:available|offered|accepted|taken|provided|possible|there)\b';

    /** "Is there Wi-Fi?", "do you iron?", "is parking free?" */
    private const string ASKS_FOR_IT = '/^(?:(?:is|are) (?:there|you|the shop|(?:the )?(?:parking|wi[\s-]?fi|internet))|do you|does (?:it|(?:the|this) (?:shop|laundry))|can (?:i|you|we)|could (?:i|you)|will you|may i)\b/i';

    /** "Can I iron there myself?", "do I have to pay for the Wi-Fi?": a "no" to these takes nothing away. */
    private const string ASKS_MORE = '/\b(?:pay for|cost|charge|fee|extra|only|need|have to|must|my own|myself|without|in the (?:washers?|machines?))\b/i';

    private const string ONLY_COINS = '/\bcoins? only\b|\b(?:only|just) (?:(?:takes?|accepts?|use|(?:(?:pay|works?|runs?) )?(?:with|by|in)) )?(?:coins?|cash)\b(?! (?:and|or|but)\b)|\bcash only\b'
        .'|\bcoins? (?:is|are) the only\b|\bcoins?, nothing else\b/i';

    /** Coins work in every shop. */
    private const string NO_COINS = '/\b(?:no|(?:do|does|can|will)(?:n[’\']t| not|not) (?:take|accept|use)) coins\b(?! (?:needed|required|left|at hand|on you|with you|in (?:your|the)))|\b(?:fully|completely|100%) cashless\b|\bcashless (?:only|shop)\b|\b(?:we|shop|laundry|machines) (?:are|is) cashless\b'
        .'|\b(?:cards?|e-?wallets?) only\b|\bonly (?:takes? |accepts? )?(?:cards?|e-?wallets?)\b/i';

    private const string SELF_SERVICE = '/\bself[\s-]service (?:laundry |laundromat |shop )?only\b|\b(?:we (?:only|just)|nothing but) wash(?:ing)? and dry(?:ing)?\b|\b(?:only|purely|entirely|strictly) self[\s-]service\b'
        .'|\b(?:no|not provide any|n[’\']t (?:have|offer|provide) any) (?:extra |other |drop-off )?services\b/iu';

    public function look(Proof $proof): iterable
    {
        $things = $this->things($proof->sheet);
        yield from $this->missing($proof, array_filter($things, fn (array $thing) => $thing['has']));
        yield from $this->coins($proof);
        if ($proof->sheet->services !== []) {
            yield from $this->selfService($proof);
        }
        yield from $this->answers($proof, $things);
    }

    /**
     * "No Wi-Fi", in a shop that has it.
     *
     * @param  array<string, array{has: bool, pattern: string, work: string|null}>  $things  what this shop has
     * @return iterable<Spotted>
     */
    private function missing(Proof $proof, array $things): iterable
    {
        foreach ($things as $what => ['pattern' => $pattern, 'work' => $work]) {
            $thing = Offers::inner($pattern);
            $no = self::NO."(?:{$thing})(?! (?:fees?|charges?|costs?|meters?|tickets?|problems?|worr|passwords?|boards?))|(?:{$thing})".self::NOT_THERE;
            $no .= match (true) {
                // "We don’t iron", "you have to iron at home".
                $work !== null => "|\\bwe (?:do not|don[’']t|cannot|can[’']t|never) (?:{$work})\\b(?! for free)|\\bhave to (?:{$work})\\b[^.;]* (?:at home|yourself)\\b",
                str_ends_with($what, 'parking bays') => '|\bnowhere to park\b|\bcan(?:not|[’\']t) park\b|\bparking is (?:hard|difficult|impossible) to find\b',
                default => '',
            };
            foreach ($proof->find("/{$no}/iu") as [$field, $text, $said, $at]) {
                [$before, $after] = Proof::around($text, $at, strlen($said));
                // "Don’t iron your shirts at home, we do it."
                $weDoIt = $before === '' && preg_match('/\b(?:yourself|at home|for you|we do it|leave it)\b/i', $after) === 1;
                // "Without a card you can still pay with coins."
                $otherWay = str_ends_with($what, 'payment') && preg_match('/^(?:even )?$/i', $before) === 1 && stripos($said, 'without') === 0;
                if (! $weDoIt && ! $otherWay && ! $this->isCondition($before, $after)) {
                    yield Spotted::mistake($field, $text, $at, $said, "The page says “{$said}”. This shop has {$what}.");
                }
            }
        }
    }

    /** "If you don’t have a card", and "No coins? You can also pay by card." */
    private function isCondition(string $before, string $after): bool
    {
        return preg_match('/\b(?:if|when) (?:i|you|we|they|somebody)\b[^,;]*$/i', $before) === 1 || str_starts_with($after, '?');
    }

    /**
     * "Coins only", where cards work too, and "no coins", which is wrong everywhere.
     *
     * @return iterable<Spotted>
     */
    private function coins(Proof $proof): iterable
    {
        $more = array_keys(array_filter(['cards' => $proof->sheet->cards, 'e-wallets' => $proof->sheet->ewallet]));
        $wrong = [self::NO_COINS => 'This shop takes coins'.($more === [] ? '.' : ' as well.')]
            + ($more === [] ? [] : [self::ONLY_COINS => 'This shop also takes '.implode(' and ', $more).'.']);

        foreach ($wrong as $pattern => $but) {
            foreach ($proof->find($pattern) as [$field, $text, $said, $at]) {
                [$before, $after] = Proof::around($text, $at, strlen($said));
                $fine = $proof->isOnlyAsked($field) || ! str_ends_with($field, '.question') && $this->isCondition($before, $after)
                    // "Not only coins", "you need no coins: cards work too".
                    || preg_match('/\bnot $/i', $before) === 1 || $more !== [] && preg_match('/\bneed $/i', $before) === 1
                    // "Coins and e-wallets only", "we only take cards and coins", "we only take coins, cards and e-wallets".
                    || preg_match('/\bcoins?(?:,[^.;]*)?,? (?:and|or)(?: an?| your)? $/i', $before) === 1
                    || preg_match('/^(?:,?(?: an?| your)? [\w-]+)?,? (?:and|or)(?: an?| your)? (?:coins?|cards?|e-?wallets?)\b(?! (?:do|are|won|can))/i', $after) === 1;
                if (! $fine) {
                    yield Spotted::mistake($field, $text, $at, $said, "The page says “{$said}”. {$but}");
                }
            }
        }
    }

    /**
     * "Self-service only", where somebody irons. Not "except for the shoe wash, …" or "the washers are self-service only".
     *
     * @return iterable<Spotted>
     */
    private function selfService(Proof $proof): iterable
    {
        $services = $proof->sheet->services;
        $byHand = implode('|', array_intersect_key(Offers::BY_HAND, $services));
        foreach ($proof->find(self::SELF_SERVICE) as [$field, $text, $said, $at]) {
            [$before] = Proof::around($text, $at, strlen($said));
            if (! $proof->isOnlyAsked($field) && preg_match("/\\b(?:{$byHand})/i", substr($text, 0, $at)) !== 1 && preg_match('/\bnot $|\b(?:washers?|dryers?|machines?)\b/i', $before) !== 1) {
                yield Spotted::mistake($field, $text, $at, $said, "The page says “{$said}”. This shop also has ".strtolower(implode(', ', array_column($services, 'name'))).'.');
            }
        }
    }

    /**
     * A plain "Yes" or "No" that doesn't fit its question.
     *
     * @param  array<string, array{has: bool, pattern: string, work: string|null}>  $things
     * @return iterable<Spotted>
     */
    private function answers(Proof $proof, array $things): iterable
    {
        $things['its doors open every day'] = ['has' => true, 'pattern' => '/\bopen\b.*\b(?:(?:Mon|Tues|Wednes|Thurs|Fri|Satur|Sun)days?|holidays|weekends?)\b/i', 'work' => null];
        if ($proof->sheet->openAllDay()) {
            $things['its doors open at night'] = ['has' => true, 'pattern' => '/\bopen\b.*\b(?:at night|all night|overnight|24 hours)\b/i', 'work' => null];
        }
        foreach ($proof->copy->questions as $i => ['question' => $question, 'answer' => $answer]) {
            if (preg_match(self::ASKS_FOR_IT, $question) !== 1 || preg_match(self::ASKS_MORE, $question) === 1 || preg_match('/^(yes|of course|sure|certainly|no|sorry)\b/i', $answer, $word) !== 1) {
                continue;
            }
            $asked = array_filter($things, fn (array $thing) => preg_match($thing['pattern'], $question) === 1
                || $thing['work'] !== null && preg_match("/\\bdo you (?:also )?(?:{$thing['work']})\\b/i", $question) === 1);
            // Two things in one question have no single answer, and an answer that names the thing is read by the other checks.
            if (count($asked) !== 1 || preg_match(reset($asked)['pattern'], $answer) === 1) {
                continue;
            }
            $has = reset($asked)['has'];
            if ($has === (preg_match('/^(?:no|sorry)$/i', $word[1]) === 1)) {
                yield Spotted::mistake("questions.{$i}.answer", $answer, 0, $word[1], "The answer is “{$word[1]}”, but this shop ".($has ? 'has ' : 'doesn’t have ').key($asked).'.');
            }
        }
    }

    /** @return array<string, array{has: bool, pattern: string, work: string|null}> what a shop may have, whether this one does, how a page would say it, and what somebody does there by hand */
    private function things(FactSheet $sheet): array
    {
        $things = [];
        foreach (Offers::SERVICES as $slug => $pattern) {
            $things[strtolower($sheet->services[$slug]['name'] ?? str_replace('-', ' ', $slug))] = ['has' => isset($sheet->services[$slug]), 'pattern' => $pattern, 'work' => Offers::BY_HAND[$slug]];
        }
        $thing = fn (bool $has, string $pattern) => ['has' => $has, 'pattern' => $pattern, 'work' => null];

        return [
            ...$things,
            'Wi-Fi' => $thing($sheet->wifi, Offers::WIFI),
            $sheet->parkingBays > 0 ? "{$sheet->parkingBays} parking bays" : 'parking' => $thing($sheet->parkingBays > 0, Offers::PARKING),
            'card payment' => $thing($sheet->cards, Offers::CARDS),
            'e-wallet payment' => $thing($sheet->ewallet, Offers::WALLETS),
        ];
    }
}
