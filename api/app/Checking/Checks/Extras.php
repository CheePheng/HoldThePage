<?php

namespace App\Checking\Checks;

use App\Checking\Check;
use App\Checking\Proof;
use App\Checking\Spotted;
use App\Checking\Vocabulary;
use App\Writing\FactSheet;

/**
 * Something new among the things a shop has: "dry cleaning and fabric repair", "free Wi-Fi and coffee", "coins, cards and cash".
 * Nobody can name everything a shop doesn't have. So this check knows the words that may stand there, and blames every other one.
 */
final class Extras implements Check
{
    /** Where, when, for whom and "all of them new": this may stand between two things and says nothing about them. "Cash (coins)" is no more than coins. */
    private const string ASIDE = '/\b(?:(?:in|at|inside) (?:the|our|this|every) (?:shop|laundry|store|location|facility|branch)|on[\s-]?site|for (?:(?:all|our|your) )*(?:customers|everyone|everybody|you|use)|daily|every day|(?:from )?[\d.]+ ?[ap]m to (?:midnight|[\d.]+ ?[ap]m)'
        .'|(?:one|two|three|four|some|both|all|most|half|none|each) of (?:them|which|these|those)\b[^,;:.()]*+|(?:in|at(?: \d+)?) (?-i:(?!RM\b)\p{Lu}\p{L}+(?: \p{Lu}\p{L}+)*)|cash(?= \(coins))\b/iu';

    private const string ALONG = '(?:with|plus|as well as|along with|together with)\s';

    /** What stands between two things in a list. But "we are beside the library and have a book corner" stays in one piece, to see who has it. */
    private const string BETWEEN = '/(?<!\s)(?:(?:\s*(?:[,;:()\/–—]|\s-\s))+\s*(?:(?:and|or|but)\s+)?|\s+(?:and|or|but|&)\s+(?!ha(?:s|ve)\b)|(?<!\bpay|\bcome|\bcomes|\bequipped|\bfitted|\bcomplete|\balong|\btogether)\s+(?='.self::ALONG.'))/iu';

    /** How a page starts to say what there is. The last of these counts: "we offer services including ironing". After "it is" or "you can use" comes a new list, but it need not be an offer. */
    private const string OFFER = '/^.*\b(?:(?<surely>(?:offer|sell|stock|accept|boast)(?:s|ing)?|uses|(?<!for )rents?(?: out)?|(?:provid|includ|featur)(?:es?|ing)|houses|advantage of|access to|(?:equipped|fitted|complete) with|comes? with|we (?:also )?do|also (?:have|has|serve|use)|there (?:is|are) also|services (?:are|cover|such as)'
        .'|(?:can|may) (?:also )?(?:buy|borrow|purchase)|suppl(?:y|ies)|pay\w*(?: \w+){0,3}? (?:by|with|via|using|in|through)|(?:takes?|runs? on)(?= (?:\w+ )?(?:coins?|cards?|e-?wallets?|cash|notes)))|(?<maybe>'.self::MAYBE.')|(?:this|it|we)(?:[’\'](?:s|re)| is| are)|(?:shop|laundromat|store|facility|location|place|branch)\s+\w+s|find|get|(?<!also )use|enjoy)\s+/iu';

    /** These start stories as well: "we have a cat with a hobby". So the list has to end the sentence, or to name something that is surely there. */
    private const string MAYBE = '(?:we|shop|laundry|laundromat|store|facility|location|place)\b(?:[^,;:]{0,80} and| \w+)?\s+ha(?:s|ve)(?! (?:\w+e[dn]|made|found|kept|heard|done|got|lost|met|left|told)\b)|there(?:[’\']s| is| are)(?: even| now)?';

    /** With one of these in it, a list says what the shop has: "washers, dryers and iced tea", "a free tote bag". */
    private const string SURE = '/^(?:free|complimentary)\b|\b(?:washers?|dryers?|wi-?fi|parking|bays?|services?|cards?|e-?wallets?|ironing|dry cleaning|shoe wash(?:ing)?|delivery|self-service (?:only )?(?:laundry|facility|shop)|for (?:sale|rent|hire|purchase))$/i';

    /** It is there, or it has a price: "is also provided", "can be rented", "RM 12 a piece". */
    private const string THERE = '(?:(?<done>is|are|costs?|can) )?(?:(?:also|both|all|now|always|only|just|be) )*(?:available|provided|offered|included|sold|accepted|bought|rented|purchased|found|borrowed|free|the same price|for (?:sale|rent|hire|purchase)|(?:(?:for|at|from) )?(?:only |just )?RM)\b';

    /** Small words that no thing is made of, and after which a list is over: "free Wi-Fi for browsing and streaming". */
    private const string LINK = '(?:for|at|in|on|to|from|by|with|near|besides?|behind|opposite|across|around|between|among|along|alongside|under|over|above|below|through|throughout|during|after|before|past|towards?|within|without|into|onto|off|up|down|out|per|about|against|than|as|via|beyond|except|instead|rather'
        .'|if|when|while|where|whenever|wherever|whatever|however|though|although|whether|because|since|until|till|unless|once|that|what|why|how|so|here|there|anywhere|everywhere|anytime|sometimes|too|also|every|each|all|both|again|not|never|always|often|already|just|even|still|now|then|yet|back|away|together'
        .'|apart|alone|inside|outside|please|thanks|named|called|right (?:beside|next|in|at|by|on|outside|opposite|across|behind)|next to|(?:starting|waiting|ranging) (?:at|for|from|in|to)|\p{L}{3,}ed (?:right |just )?(?:by|for|to|at|in|on|with|near|beside|next|opposite|across|behind))\b';

    /** Verbs, and whom they are about: "and the big one holds a duvet" is a new thought, not the next thing in a list. But "stain checks are free" is a thing. */
    private const string NO_THING = '(?:is|are|was|were|be|been|has|have|had|does|did|can|could|will|would|may|might|must|should|\p{L}+n[’\']t|(?:do|go|take|make|give|leave|come|save|use|choose|close|charge|cost|run|last|need|keep|let|get|stay|stand|wait|open|fit|hold|ask|sit|sleep|mean|bring|turn|know|say|like|want|hope|read|pay'
        .'|add|find|try|opt|see|call|work|ensure|allow|enjoy|relax|handle|tackle|pick|throw|check|watch|meet|spend|look|feel|remember|forget|insert|press start|got|catch|beat|tap|scan|load|carry|swap|stream|browse|grab|skip|belong|put|fill)(?:e?s)?(?! (?:is|are)\b)|starts|(?:mak|giv|leav|sav|tak|keep|lett|gett|ensur|allow)ing'
        .'|available|provided|offered|included|sold|accepted|and|or|of|RM|a|an|the|you|yours?|we|us|ours?|they|them|theirs?|it|its|he|him|his|she|hers?|i|me|my|mine|this|these|those|which|who|whose|\p{L}+sel(?:f|ves)|sorry|no|zero|nothing|nobody|none|less|fewer|some|any|neither|nor)\b';

    private const string WORD = '(?!'.self::LINK.'|'.self::NO_THING.')[\p{L}\d][\p{L}\d’\'-]*+';

    /** One thing: "a wide range of dryers", "umbrellas for rent". Then it is there, or the list is over, or the next thing follows. */
    private const string THING = '/^(?:'.self::ALONG.')?(?!\p{L}+ (?:up|out|off|down|back|away)\b)(?:(?:a|an|the|our|some|any|both|either|also|even|just|only|these|those|this|its|all|every|each|another|by|via|using)\s+)*+'
        .'(?<thing>'.self::WORD.'(?: (?:of (?:(?:a|an|the|our) )?)?'.self::WORD.'){0,5}+(?: (?:available )?for (?:sale|rent|hire|purchase))?+)(?:\s++(?:(?<there>'.self::THERE.')|(?<link>'.self::LINK.'|(?:are|stand|wait|work)\b))|[^\p{L}\d]*$)/iu';

    public function look(Proof $proof): iterable
    {
        $known = $this->known($proof->sheet);
        foreach ($proof->copy->fields() as $field => $text) {
            // Headings name topics, a headline tells the cat's story, and a customer may ask for anything.
            if ($field !== 'intro' && $field !== 'description' && preg_match('/\.(?:body|answer)$/', $field) !== 1) {
                continue;
            }
            for ($at = 0; $at < strlen($text); $at = $start + strlen($sentence)) {
                [$sentence, $start] = Proof::sentence($text, $at);
                // "Hate ironing?" offers nothing yet.
                foreach (str_ends_with(rtrim($sentence), '?') ? [] : $this->offered($sentence, $proof->sheet->catName) as [$thing, $where]) {
                    if ($this->isNew($thing, $known) && ! Proof::isDenied($text, $start + $where, strlen($thing))) {
                        yield Spotted::mistake($field, $text, $start + $where, $thing, "The page mentions “{$thing}”. The fact sheet says nothing about it.");
                    }
                }
            }
        }
    }

    /** @return list<array{string, int}> what a sentence says there is, and where */
    private function offered(string $sentence, string $cat): array
    {
        $isStory = preg_match('/(?<!wet )\b(?:cat|tabby|calico|tortoiseshell|s?he|him|hers?|his|'.preg_quote($cat, '/').')\b/iu', $sentence) === 1;
        $sentence = (string) preg_replace_callback(self::ASIDE, fn (array $match) => str_repeat(' ', strlen($match[0])), $sentence);
        // "Washing, drying and pleating" is one list, number $n. It counts if the page offers it, or if something in it is surely there.
        // The list in $maybe also counts if the sentence ends with it. The one in $loose stands behind a "for".
        $lists = $counts = [];
        $n = 1;
        $maybe = $loose = $end = 0;
        foreach (preg_split(self::BETWEEN, $sentence, -1, PREG_SPLIT_OFFSET_CAPTURE) ?: [] as [$piece, $at]) {
            // "Tried and tested: washers and dryers" says nothing about the first two. But "steam cleaning: RM 12" does.
            $gap = substr($sentence, $end, $at - $end);
            if (str_contains($gap, ':') && preg_match('/^'.self::THERE.'/iu', $piece) !== 1) {
                $counts[$n + 1] = $counts[$n] ?? false;
                $maybe += $maybe === $n ? 1 : 0;
                $n++;
            }
            $end = $at + strlen($piece);
            if (preg_match(self::OFFER, $piece, $match) === 1) {
                // "Kopi offers moral support": where the cat comes in, only what "we" offer counts.
                $counts[++$n] = ($match['surely'] ?? '') !== '' && (! $isStory || preg_match('/\b(?:we|you|shop|laundry)\b/i', $match[0]) === 1);
                $maybe = ($match['maybe'] ?? '') !== '' && ! $isStory ? $n : 0;
                $piece = substr($piece, strlen($match[0]));
                $at += strlen($match[0]);
            }
            // "Ironing is RM 4 a piece, along with pleating": the list was over, and goes on.
            $counts[$n] ??= ($counts[$n - 1] ?? false) && preg_match('/^'.self::ALONG.'/i', $piece) === 1;
            // "The shop is open all night, with a watchman."
            $maybe = ! $isStory && str_contains($gap, ',') && preg_match('/^with\s/i', $piece) === 1 ? $n : $maybe;
            if (preg_match(self::THING, $piece, $match, PREG_OFFSET_CAPTURE) === 1) {
                $isSure = ! $isStory && (($match['there'][0] ?? '') !== '' || preg_match(self::SURE, $match['thing'][0]) === 1);
                // "For films and homework, free parking": what a "for" speaks of ends where something sure begins.
                $n += $isSure && $n === $loose ? 1 : 0;
                $lists[$n][] = [$match['thing'][0], $at + $match['thing'][1]];
                $counts[$n] = ($counts[$n] ?? false) || $isSure;
                // After "is available" or "for" the list is over.
                $loose = ($match['link'][0] ?? '') !== '' ? $n + 1 : $loose;
                $n += ($match['done'][0] ?? '') !== '' || ($match['link'][0] ?? '') !== '' ? 1 : 0;
            } else {
                // "These services, along with pleating, are provided on-site": the end speaks for the whole list.
                $counts[$n] = $counts[$n] || preg_match('/^'.self::THERE.'/iu', $piece) === 1;
                $n += 2;
            }
        }
        // "There are lockers."
        $counts[$n] = ($counts[$n] ?? false) || $maybe === $n;

        return array_merge(...array_values(array_filter($lists, fn (int $n) => $counts[$n], ARRAY_FILTER_USE_KEY)));
    }

    /** @param array{anyhow: array<string, bool>, things: array<string, bool>, kinds: array<string, bool>} $known */
    private function isNew(string $thing, array $known): bool
    {
        // What is only praise is for Promises to judge, and "crease-free" is no thing.
        $thing = mb_strtolower((string) preg_replace([Promises::SOFT, '/\p{L}+-free\b/iu'], '', $thing));
        $isIn = fn (string $word, array $words) => isset($words[$word]) || isset($words[(string) preg_replace(['/(?<=\p{L}{2})ies$/u', '/(?<=ss|x|ch|sh)es$|s$/'], ['y', ''], $word)]);
        preg_match_all('/[\p{L}\d]{2,}/u', $thing, $words);
        // "Wedding dresses" are dresses.
        if ($isIn((string) end($words[0]), $known['anyhow'])) {
            return false;
        }
        $all = $known['anyhow'] + $known['things'] + $known['kinds'];
        preg_match_all('/\b(?!(?:of|the|our)\b)(\p{L}+)[\s-](?=(?:cleaning|washing|wash|drying|care|services?|areas?|rooms?|corners?|sheets?|credit)\b)/u', $thing, $before);

        // "Door-to-door", "do-it-yourself", "13", "Sunday", and what only describes: "neatly", "useful", "spacious", "dependable".
        return array_any($words[0], fn (string $word) => ! $isIn($word, $all) && preg_match('/^(?:'.self::LINK.'|of|an|the|our|and|do|it|yourself)$|\d|(?:ly|days?|ful|ous|less|\p{L}{3}[ai]ble)$/iu', $word) !== 1)
            || array_any($before[1], fn (string $word) => $isIn($word, $all) && ! $isIn($word, $known['kinds']));
    }

    /** @return array{anyhow: array<string, bool>, things: array<string, bool>, kinds: array<string, bool>} the words a page about this shop may use */
    private function known(FactSheet $sheet): array
    {
        $words = fn (string ...$texts) => array_fill_keys(preg_split('/[^\p{L}\d]+/u', mb_strtolower(implode(' ', $texts))) ?: [], true);

        return [
            'anyhow' => $words(Vocabulary::ANYHOW, isset($sheet->services['shoe-wash']) ? Vocabulary::SHOES : ''),
            'things' => $words(Vocabulary::THINGS, $sheet->toText(), $sheet->cards ? 'card credit debit bank contactless' : '', $sheet->ewallet ? 'wallet phone mobile app qr code digital contactless' : ''),
            'kinds' => $words(Vocabulary::KINDS, ...array_values(array_intersect_key(Vocabulary::SERVICES, $sheet->services))),
        ];
    }
}
