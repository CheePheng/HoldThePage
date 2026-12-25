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
    /** What a price buys, right after it: "per kg", "a piece", "for each load". */
    private const string UNIT = '/^\s*(?:(?:for )?(?:per|an?|each|every|one)|\/)\s?(kg|kilo(?:gram)?|piece|item|garment|shirt|pair|shoe|trip|load|wash|bag|person|hour|day)\b/i';

    /** Other words for the units on the fact sheet. Drying is paid by the minute, so none of these fit. */
    private const array SAME_UNIT = [
        'per kg' => ['kg', 'kilo', 'kilogram'], 'a piece' => ['piece', 'item', 'garment', 'shirt'], 'a pair' => ['pair'], 'a trip' => ['trip'], 'a load' => ['load', 'wash', 'bag'],
    ];

    /** Beside a price, these are about the service even where they promise nothing: "if you need to iron, it is RM 4". */
    private const array SERVICES = [...Offers::SERVICES, 'ironing' => '/\biron(?:ing|ed)?\b/i', 'shoe-wash' => '/\b(?:shoes?|sneakers|footwear)\b/i'];

    /** A wash without its size: "washers from RM 5". */
    private const string WASHING = '/(?<!shoe )(?<!shoe-)\b(?:washers?|washing machines?|wash(?:es|ing)?|machines?|loads?|laundry)\b(?!(?: and |-and-)fold| (?:\w+ )?shoes)/i';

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
     * @param  array{string, int|null, string|null}  $thing
     * @return iterable<Spotted>
     */
    private function unit(string $field, string $text, Number $price, array $thing): iterable
    {
        [$what, , $unit] = $thing;
        if ($unit !== null && preg_match(self::UNIT, substr($text, $price->end()), $match) === 1 && ! in_array(strtolower($match[1]), self::SAME_UNIT[$unit] ?? [], true)) {
            $said = ltrim($match[0]);
            yield Spotted::mistake($field, $text, $price->end() + strlen($match[0]) - strlen($said), $said, "The page says “{$said}” for {$what}. The price is {$unit}.", $unit);
        }
    }

    /**
     * What a price may be for: one thing when the sentence leaves no doubt, otherwise everything named next to it.
     *
     * @return list<array{string, int|null, string|null}>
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

        // One price more than things? It may be the washers'. "Washers from RM 5 and dryers from RM 1".
        $washing = array_column($sheet->washers, 'sen');
        if ($things !== [] && count($things) < count($prices) && $washing !== [] && preg_match(self::WASHING, $sentence, $match, PREG_OFFSET_CAPTURE) === 1) {
            $things[$match[0][1]] ??= [strtolower($match[0][0]), in_array($price->value, $washing, true) ? $price->value : min($washing), 'a load'];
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

    /** @return array<int, array{string, int|null, string|null}> the things a text names, by position: what, its price, and what that buys */
    private function things(string $text, FactSheet $sheet): array
    {
        $things = [];
        foreach (NumberReader::read($text) as $number) {
            if ($number->kind === NumberKind::Weight) {
                $things[$number->at] = ["{$number->value} kg", $sheet->washers[$number->value]['sen'] ?? null, 'a load'];
            }
        }
        // "The biggest washer", "a large load", unless the size stands beside it.
        if ($things === [] && $sheet->washers !== [] && preg_match('/\b(?:smallest|biggest|largest|(?:small|big|large)(?= load)) (?:washer|machine|load|size)\b/i', $text) === 1) {
            preg_match_all('/\b(?:(smallest|small(?= load))|biggest|largest|(?:big|large)(?= load))\b/i', $text, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            foreach ($found as $match) {
                $kg = ($match[1][0] ?? '') !== '' ? min(array_keys($sheet->washers)) : max(array_keys($sheet->washers));
                $things[$match[0][1]] = ["{$kg} kg", $sheet->washers[$kg]['sen'], 'a load'];
            }
        }
        foreach (self::SERVICES as $slug => $pattern) {
            if (preg_match(isset($sheet->services[$slug]) ? $pattern : Offers::SERVICES[$slug], $text, $match, PREG_OFFSET_CAPTURE) === 1) {
                $things[$match[0][1]] = [strtolower($match[0][0]), $sheet->services[$slug]['sen'] ?? null, $sheet->services[$slug]['unit'] ?? null];
            }
        }
        if (preg_match('/\b(?:dry|dries|dryers?|drying|tumble)\b(?![\s-]?clean)(?!(?:,| and)? (?:and )?fold)/i', $text, $match, PREG_OFFSET_CAPTURE) === 1) {
            $things[$match[0][1]] = $this->drying($sheet);
        }
        ksort($things);

        return $things;
    }

    /** @return array{string, int, string} */
    private function drying(FactSheet $sheet): array
    {
        return ['drying', 100, "for {$sheet->dryerMinutes} minutes"];
    }
}
