<?php

namespace App\Checking\Checks;

use App\Checking\Check;
use App\Checking\Number;
use App\Checking\NumberKind;
use App\Checking\NumberReader;
use App\Checking\Proof;
use App\Checking\Spotted;
use App\Writing\FactSheet;

/** Every price must be on the fact sheet, and belong to the thing the sentence is about. */
final class Prices implements Check
{
    private const string MEASURE = '(?:kg|kilo(?:gram(?:me)?)?|piece|item|garment|shirt|pair|shoe|trip|way(?! or)|load|wash|bag|set|basket|bundle|person|minute|hour|day)\b';

    /** What a price buys, right after it: "per kg", "a piece", "for each load". Whatever follows a "per" is meant as one: "per suitcase", "per small basket". */
    private const string UNIT = '/^\s*(?:(?:for )?per (?:(?:[\p{L}-]+ ){0,2}?'.self::MEASURE.'|[\p{L}-]+)|(?:(?:for )?(?:an?|each|every|one)|\/)\s?'.self::MEASURE.')/iu';

    /** Other words for the units on the fact sheet. Drying is paid by the minute, so none of these fit. */
    private const array SAME_UNIT = [
        'per kg' => 'kg|kilo(?:gram(?:me)?)?', 'a pair' => 'pair', 'a trip' => 'trip|ride|run|visit|pick-?up|collection|delivery',
        'a load' => 'load|wash|cycle|spin|machine|washer|drum|use|run|go|turn|round|batch|bag|basket|bundle|pile|set',
        'a piece' => 'piece|item|garment|article|shirt|blouse|dress|skirt|suit|jacket|blazer|coat|gown|robe|uniform|costume|baju|kurung|kebaya|sari|pair of (?:trousers|pants|jeans|shorts)|tie|scarf|sheet|tablecloth|towel|blanket|duvet|cover|curtain',
    ];

    /** Beside a price, these are about the service even where they promise nothing: "if you need to iron, it is RM 4". */
    private const array SERVICES = [...Offers::SERVICES, 'ironing' => '/\biron(?:ing|ed)?\b/i', 'shoe-wash' => '/\b(?:shoes?|sneakers|footwear)\b/i'];

    /** A wash without its size: "washers from RM 5". */
    private const string WASHING = '/(?<!shoe )(?<!shoe-)\b(?:washers?|washing machines?|wash(?:es|ing)?|machines?|loads?|laundry)\b(?!(?: and |-and-)fold| (?:\w+ )?shoes)/i';

    /** What may stand between a thing and its price: "dryers from RM 1", "wash your clothes for only RM 5". */
    private const string LINK = '/^(?:[\s:(]|\b(?:from|at|for|is|are|costs?|starts?|starting|available|priced|only|just|services?|wash(?:ers?|es|ing)?|cleaning|machines?|loads?|laundry|clothes|your?|them|it)\b)*$/i';

    public function look(Proof $proof): iterable
    {
        $known = [100, ...array_column($proof->sheet->washers, 'sen'), ...array_column($proof->sheet->services, 'sen')];

        foreach ($proof->each(NumberKind::Money) as [$field, $text, $price]) {
            // "How much is a large load?" "RM 14."
            $question = str_ends_with($field, '.answer') ? $proof->copy->fields()[str_replace('.answer', '.question', $field)] : '';
            $things = $this->about($text, $price, $proof->sheet) ?: array_values($this->things($question, $proof->sheet));
            $right = array_values(array_unique(array_filter(array_column($things, 1), fn (?int $sen) => $sen !== null)));

            if (count($things) === 1 && $right !== [] && $right[0] !== $price->value) {
                yield Spotted::mistake($field, $text, $price->at, $price->text,
                    "The page says {$price->text} for {$things[0][0]}. The fact sheet says ".FactSheet::money($right[0]).'.', FactSheet::money($right[0]));
            } elseif (! in_array($price->value, $right === [] ? $known : $right, true)) {
                yield Spotted::mistake($field, $text, $price->at, $price->text, in_array($price->value, $known, true)
                    ? "{$price->text} belongs to something else on the fact sheet."
                    : "{$price->text} isn’t a price on the fact sheet.");
            } elseif (count($things) === 1) {
                yield from $this->unit($field, $text, $price, $things[0]);
            }
        }
    }

    /**
     * A right price for the wrong amount: "RM 4 a piece" for what is RM 4 per kg.
     *
     * @param  array{string, int|null, string|null, int}  $thing
     * @return iterable<Spotted>
     */
    private function unit(string $field, string $text, Number $price, array $thing): iterable
    {
        [$what, , $unit] = $thing;
        $after = substr($text, $price->end());
        if ($unit !== null && preg_match(self::UNIT, $after, $match) === 1 && ! $this->isUnit($unit, $after)) {
            $said = ltrim($match[0]);
            yield Spotted::mistake($field, $text, $price->end() + strlen($match[0]) - strlen($said), $said, "The page says “{$said}” for {$what}. The price is {$unit}.", $unit);
        }
    }

    /** "Per large load" is a load, and "per cycle of 8 minutes" is paid by the minute. */
    private function isUnit(string $unit, string $after): bool
    {
        return isset(self::SAME_UNIT[$unit])
            ? preg_match('/^\W*(?:(?!'.self::MEASURE.')[\p{L}-]+ ){0,3}?(?:'.self::SAME_UNIT[$unit].')s?\b/iu', $after) === 1
            : NumberReader::first(substr($after, 0, 40)) === NumberReader::first($unit);
    }

    /**
     * What a price may be for: one thing when the sentence leaves no doubt, otherwise everything named next to it.
     *
     * @return list<array{string, int|null, string|null, int}>
     */
    private function about(string $text, Number $price, FactSheet $sheet): array
    {
        [$sentence, $start] = Proof::sentence($text, $price->at);
        $at = $price->at - $start;
        $things = $this->things($sentence, $sheet);
        // Only drying is paid by the minute: "RM 1 per 8 minutes".
        if (preg_match('/^\s*(?:per|for|buys|gives|gets)\b[^.,;\d]{0,12}\d+ min/i', substr($text, $price->end())) === 1) {
            return [$this->drying($sheet)];
        }

        $prices = [];
        foreach (NumberReader::read($sentence) as $number) {
            if ($number->kind === NumberKind::Money && preg_match('/^\s*(?:per|for)\s+\d+ min/i', substr($sentence, $number->end())) !== 1) {
                $prices[] = $number->at;
            }
        }
        if (count($prices) < count(array_filter(NumberReader::read($sentence), fn (Number $number) => $number->kind === NumberKind::Money))) {
            $things = array_filter($things, fn (array $thing) => $thing[0] !== 'drying');
        }

        $washing = $this->washing($sentence, $at, $price, $sheet);
        if ($things === []) {
            // Alone, only the word itself will do: "washing for you from RM 4.50" is wash and fold, and a dryer is a machine, too.
            $washing = array_filter($washing, fn (array $thing) => preg_match('/^wash(?:ers?|ing machines?)$/', $thing[0]) === 1);
        }
        $rightBefore = $this->rightBefore($sentence, $at, $prices, $things, $washing);
        if ($rightBefore !== []) {
            return $rightBefore;
        }

        // One price more than things? It may be the washers'. "RM 5 for washing, RM 1 for drying".
        if ($things !== [] && count($things) < count($prices)) {
            $things += array_slice($washing, 0, 1, true);
            ksort($things);
        }

        // As many things as prices: they go together in order. "RM 5 for 10 kg, RM 8 for 15 kg", "10 and 15 kg cost RM 5 and RM 8".
        if (count($things) === count($prices)) {
            return [array_values($things)[(int) array_search($at, $prices, true)]];
        }

        // Otherwise the things up to the next price on either side. "Washers for 10, 15 and 25 kg start at RM 5".
        $before = max([-1, ...array_filter($prices, fn (int $other) => $other < $at)]);
        $after = min([PHP_INT_MAX, ...array_filter($prices, fn (int $other) => $other > $at)]);

        return array_values(array_filter($things, fn (int $where) => $where > $before && $where < $after, ARRAY_FILTER_USE_KEY));
    }

    /**
     * "Washers from RM 5, dryers from RM 1, plus ironing": when every price comes right after what it is for, the ironing has none.
     *
     * @param  list<int>  $prices
     * @param  array<int, array{string, int|null, string|null, int}>  $things
     * @param  array<int, array{string, int|null, string|null, int}>  $washing
     * @return list<array{string, int|null, string|null, int}>
     */
    private function rightBefore(string $sentence, int $at, array $prices, array $things, array $washing): array
    {
        $rightBefore = [];
        $from = 0;
        foreach ($prices as $price) {
            $since = fn (array $things): array => array_filter($things, fn (int $where) => $where >= $from && $where < $price, ARRAY_FILTER_USE_KEY);
            $linked = fn (array $things): bool => $things !== [] && preg_match(self::LINK, substr($sentence, $end = end($things)[3], max(0, $price - $end))) === 1;

            $named = $since($things);
            if (! $linked($named)) {
                // Washers only count without a size: "the big 15 kg washers for RM 5" is about 15 kg.
                $sized = array_filter($named, fn (array $thing) => str_ends_with($thing[0], ' kg')) !== [];
                $named = $sized ? [] : [...$named, ...$since($washing)];
                if (! $linked($named)) {
                    return [];
                }
            }
            if ($price === $at) {
                $rightBefore = array_values($named);
            }
            $from = $price;
        }

        return $rightBefore;
    }

    /**
     * Washers without a size, by position. The price of any size is right for them. "We get your laundry for RM 9 a trip" isn’t about washers.
     *
     * @return array<int, array{string, int|null, string|null, int}>
     */
    private function washing(string $sentence, int $at, Number $price, FactSheet $sheet): array
    {
        $prices = array_column($sheet->washers, 'sen');
        if ($prices === []) {
            return [];
        }
        $after = substr($sentence, $at + strlen($price->text));
        $byTheLoad = preg_match(self::UNIT, $after) !== 1 || $this->isUnit('a load', $after);

        $washing = [];
        preg_match_all(self::WASHING, $sentence, $found, PREG_OFFSET_CAPTURE);
        foreach ($found[0] as [$said, $where]) {
            $end = $where + strlen($said);
            $washing[$where] = $byTheLoad || preg_match('/\b(?:wash|your laundry)$/i', substr($sentence, 0, $end)) !== 1
                ? [strtolower($said), in_array($price->value, $prices, true) ? $price->value : min($prices), 'a load', $end]
                : [strtolower($said), null, null, $end];
        }

        return $washing;
    }

    /** @return array<int, array{string, int|null, string|null, int}> the things a text names, by position: what, its price, what that buys, and where its name ends */
    private function things(string $text, FactSheet $sheet): array
    {
        $things = [];
        foreach (NumberReader::read($text) as $number) {
            if ($number->kind === NumberKind::Weight) {
                $things[$number->at] = ["{$number->value} kg", $sheet->washers[$number->value]['sen'] ?? null, 'a load', $number->end()];
            }
        }
        // "The biggest washer", "a large load", unless the size stands beside it.
        if ($things === [] && $sheet->washers !== [] && preg_match('/\b(?:smallest|biggest|largest|(?:small|big|large)(?= load)) (?:washer|machine|load|size)\b/i', $text) === 1) {
            preg_match_all('/\b(?:(smallest|small(?= load))|biggest|largest|(?:big|large)(?= load))\b/i', $text, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            foreach ($found as $match) {
                $kg = ($match[1][0] ?? '') !== '' ? min(array_keys($sheet->washers)) : max(array_keys($sheet->washers));
                $things[$match[0][1]] = ["{$kg} kg", $sheet->washers[$kg]['sen'], 'a load', $match[0][1] + strlen($match[0][0])];
            }
        }
        foreach (self::SERVICES as $slug => $pattern) {
            if (preg_match(isset($sheet->services[$slug]) ? $pattern : Offers::SERVICES[$slug], $text, $match, PREG_OFFSET_CAPTURE) === 1) {
                $things[$match[0][1]] = [strtolower($match[0][0]), $sheet->services[$slug]['sen'] ?? null, $sheet->services[$slug]['unit'] ?? null, $match[0][1] + strlen($match[0][0])];
            }
        }
        if (preg_match('/\b(?:dry|dries|dryers?|drying|tumble)\b(?![\s-]?clean)(?!(?:,| and)? (?:and )?fold)/i', $text, $match, PREG_OFFSET_CAPTURE) === 1) {
            $things[$match[0][1]] = $this->drying($sheet, $match[0][1] + strlen($match[0][0]));
        }
        ksort($things);

        return $things;
    }

    /** @return array{string, int, string, int} */
    private function drying(FactSheet $sheet, int $end = 0): array
    {
        return ['drying', 100, "for {$sheet->dryerMinutes} minutes", $end];
    }
}
