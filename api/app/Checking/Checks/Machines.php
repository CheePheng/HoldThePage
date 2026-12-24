<?php

namespace App\Checking\Checks;

use App\Checking\Check;
use App\Checking\Number;
use App\Checking\NumberKind;
use App\Checking\Proof;
use App\Checking\Spotted;
use App\Writing\FactSheet;

/** Sizes, how many of everything, and how long a wash takes. */
final class Machines implements Check
{
    public function look(Proof $proof): iterable
    {
        $sheet = $proof->sheet;
        $sizes = array_keys($sheet->washers);

        foreach ($proof->each(NumberKind::Weight) as [$field, $text, $weight]) {
            if (! in_array($weight->value, $sizes, true)) {
                yield Spotted::mistake($field, $text, $weight->at, $weight->text,
                    "The page says {$weight->text}. The washers take ".$this->list($sizes).' kg.');
            }
        }

        $counts = iterator_to_array($proof->each(NumberKind::Count), false);
        foreach ($counts as [$field, $text, $count]) {
            $sentence = Proof::sentence($text, $count->at)[1];
            $dryersToo = array_any($counts, fn (array $other) => $other[0] === $field && $other[2]->of === 'dryers' && Proof::sentence($text, $other[2]->at)[1] === $sentence);
            $right = $this->howMany($text, $count, $sheet, $dryersToo);
            if ($right !== [] && ! in_array($count->value, $right, true) && ! ($count->value < $right[0] && $this->isJustUse($text, $count))) {
                $what = ['washers' => 'washers', 'dryers' => 'dryers', 'bays' => 'parking bays', 'sizes' => 'washer sizes'][$count->of] ?? 'machines';
                yield Spotted::mistake($field, $text, $count->at, $count->text,
                    "The page counts {$count->text} {$what}. The fact sheet says {$right[0]}.", (string) $right[0]);
            }
        }

        foreach ($proof->each(NumberKind::Minutes) as [$field, $text, $time]) {
            if ($time->value === $sheet->washMinutes || $time->value === $sheet->dryerMinutes) {
                continue;
            }
            $drying = preg_match('/dry/i', Proof::sentence($text, $time->at)[0]) === 1;
            if (preg_match('/\d/', $time->text) === 1) {
                yield Spotted::mistake($field, $text, $time->at, $time->text, $drying
                    ? "The page says {$time->text}. RM 1 dries for {$sheet->dryerMinutes} minutes, and a wash takes {$sheet->washMinutes}."
                    : "The page says {$time->text}. A wash takes {$sheet->washMinutes} minutes.");
            } else {
                yield Spotted::remark($field, $text, $time->at, $time->text, "“{$time->text}” is a guess: the fact sheet gives no such time.");
            }
        }
    }

    /** "Fill two washers at once" is about using them, "there are two washers" about how many the shop has. */
    private function isJustUse(string $text, Number $count): bool
    {
        [$sentence, $start] = Proof::sentence($text, $count->at);
        $before = substr($sentence, 0, $count->at - $start);

        return preg_match('/\b(?:there (?:are|is)|have|has|with|our|offers?|find|choose|choice|of|total|all|equipped)\b[^,;]{0,40}$|^\s*$/i', $before) !== 1;
    }

    /** @return list<int> the counts that would be right here, the likeliest first; none when it isn't clear what is counted */
    private function howMany(string $text, Number $count, FactSheet $sheet, bool $dryersToo): array
    {
        $washers = array_sum(array_column($sheet->washers, 'howMany'));

        switch ($count->of) {
            case 'dryers':
                return [$sheet->dryers];
            case 'bays':
                return [$sheet->parkingBays];
            case 'sizes':
                return [count($sheet->washers)];
            case 'washers':
                // "six 10 kg washers" counts one size, "twelve washers" all of them, "20 machines" the dryers too.
                if (preg_match('/^\s+(\d+)[\s-]?(?:kg|kilo)/i', substr($text, $count->end()), $size) === 1) {
                    $one = $sheet->washers[(int) $size[1]]['howMany'] ?? null;

                    return $one === null ? [] : [$one];
                }

                // "For drying, we have 7 machines": the machines are the dryers. But not in "9 machines, 11 dryers".
                $sentence = Proof::sentence($text, $count->at)[0];
                if (! $dryersToo && preg_match('/\bdry/i', $sentence) === 1 && preg_match('/\bwash/i', $sentence) !== 1) {
                    return [$sheet->dryers];
                }

                return [$washers, $washers + $sheet->dryers, ...array_column($sheet->washers, 'howMany')];
            default:
                return [];
        }
    }

    /** @param list<int> $sizes */
    private function list(array $sizes): string
    {
        $last = array_pop($sizes);

        return $sizes === [] ? (string) $last : implode(', ', $sizes)." and {$last}";
    }
}
