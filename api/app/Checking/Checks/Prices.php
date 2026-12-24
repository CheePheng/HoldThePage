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
    public function look(Proof $proof): iterable
    {
        $known = [100, ...array_column($proof->sheet->washers, 'sen'), ...array_column($proof->sheet->services, 'sen')];

        foreach ($proof->each(NumberKind::Money) as [$field, $text, $price]) {
            $things = $this->about($text, $price, $proof->sheet);
            $right = array_values(array_unique(array_filter(array_column($things, 1), fn (?int $sen) => $sen !== null)));

            if (count($things) === 1 && $right !== [] && $right[0] !== $price->value) {
                yield Spotted::mistake($field, $text, $price->at, $price->text,
                    "The page says {$price->text} for {$things[0][0]}. The fact sheet says ".FactSheet::money($right[0]).'.', FactSheet::money($right[0]));
            } elseif (! in_array($price->value, $right === [] ? $known : $right, true)) {
                yield Spotted::mistake($field, $text, $price->at, $price->text, in_array($price->value, $known, true)
                    ? "{$price->text} belongs to something else on the fact sheet."
                    : "{$price->text} isn’t a price on the fact sheet.");
            }
        }
    }

    /**
     * What a price may be for: one thing when the sentence leaves no doubt, otherwise everything named next to it.
     *
     * @return list<array{string, int|null}>
     */
    private function about(string $text, Number $price, FactSheet $sheet): array
    {
        [$sentence, $start] = Proof::sentence($text, $price->at);
        $at = $price->at - $start;
        $things = $this->things($sentence, $sheet);
        $prices = [];
        foreach (NumberReader::read($sentence) as $number) {
            if ($number->kind === NumberKind::Money) {
                $prices[] = $number->at;
            }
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

    /** @return array<int, array{string, int|null}> the things a text names, with their price, by position */
    private function things(string $text, FactSheet $sheet): array
    {
        $things = [];
        foreach (NumberReader::read($text) as $number) {
            if ($number->kind === NumberKind::Weight) {
                $things[$number->at] = ["{$number->value} kg", $sheet->washers[$number->value]['sen'] ?? null];
            }
        }
        foreach (Offers::SERVICES as $slug => $pattern) {
            if (preg_match($pattern, $text, $match, PREG_OFFSET_CAPTURE) === 1) {
                $things[$match[0][1]] = [strtolower($match[0][0]), $sheet->services[$slug]['sen'] ?? null];
            }
        }
        if (preg_match('/\b(?:dry|dries|dryers?|drying|tumble)\b(?![\s-]?clean)/i', $text, $match, PREG_OFFSET_CAPTURE) === 1) {
            $things[$match[0][1]] = ['drying', 100];
        }
        ksort($things);

        return $things;
    }
}
