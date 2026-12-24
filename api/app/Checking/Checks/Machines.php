<?php

namespace App\Checking\Checks;

use App\Checking\Check;
use App\Checking\Number;
use App\Checking\NumberKind;
use App\Checking\NumberReader;
use App\Checking\Proof;
use App\Checking\Spotted;
use App\Writing\FactSheet;

/** Sizes, how many of everything, and how long a wash takes. */
final class Machines implements Check
{
    /** "four for 15 kg", "two of them take 25 kg", but not "RM 5 for 10 kg". */
    private const string OF_ONE_SIZE = '/(?<!RM|RM |[\d.,])\b(?<count>\d+|one|two|three|four|five|six|seven|eight|nine|ten|eleven|twelve)\b'
        .'(?: (?:of (?:them|these|those|which|our \w+)|(?:big |small |large )?washers?|(?:washing )?machines?|units?|ones?))?'
        .' (?:(?:that|which|each) )?(?:for|of|takes?|taking|holds?|holding|with|fits?|handles?|are|is|at)(?: (?:up to|loads? of|a|each)){0,2} (?<kg>\d+)[\s-]?(?:kg|kilo)/i';

    /** "Half an hour" is only vague for a wash of 32 minutes, and wrong for one of 38. */
    private const int CLOSE_ENOUGH = 3;

    public function look(Proof $proof): iterable
    {
        yield from $this->sizes($proof);
        yield from $this->ofOneSize($proof);
        yield from $this->counts($proof);
        yield from $this->times($proof);
    }

    /** @return iterable<Spotted> */
    private function sizes(Proof $proof): iterable
    {
        $sizes = array_keys($proof->sheet->washers);
        if ($sizes === []) {
            return;
        }
        foreach ($proof->each(NumberKind::Weight) as [$field, $text, $weight]) {
            if (! in_array($weight->value, $sizes, true)) {
                yield Spotted::mistake($field, $text, $weight->at, $weight->text,
                    "The page says {$weight->text}. The washers take ".$this->list($sizes).' kg.');
            }
        }
        // "The biggest washer takes 15 kg", when there is one for 25.
        foreach ($proof->find('/\b(?:smallest|biggest|largest)\b[^.;:,\d]{0,40}?\K\d+[\s-]?(?:kg|kilos?)\b/i') as [$field, $text, $said, $at]) {
            $before = substr($text, 0, $at);
            $smallest = strripos($before, 'smallest') > max(strripos($before, 'biggest'), strripos($before, 'largest'));
            $right = $smallest ? min($sizes) : max($sizes);
            if ((int) $said !== $right) {
                yield Spotted::mistake($field, $text, $at, $said, "The page says {$said}. The ".($smallest ? 'smallest' : 'biggest')." washer takes {$right} kg.", "{$right} kg");
            }
        }
    }

    /** @return iterable<Spotted> */
    private function ofOneSize(Proof $proof): iterable
    {
        foreach ($proof->find(self::OF_ONE_SIZE) as [$field, $text, $said, $at]) {
            preg_match(self::OF_ONE_SIZE, $said, $match);
            ['count' => $words, 'kg' => $kg] = $match + ['count' => '', 'kg' => ''];
            $count = new Number(NumberKind::Count, $words, $at, NumberReader::first($words), 'washers');
            $right = $proof->sheet->washers[(int) $kg]['howMany'] ?? $count->value;
            if ($count->value !== $right && ! ($count->value < $right && $this->isJustUse($text, $count))) {
                yield Spotted::mistake($field, $text, $at, $words, "The page counts {$words} washers of {$kg} kg. The fact sheet says {$right}.", (string) $right);
            }
        }
    }

    /** @return iterable<Spotted> */
    private function counts(Proof $proof): iterable
    {
        $counts = iterator_to_array($proof->each(NumberKind::Count), false);
        foreach ($counts as [$field, $text, $count]) {
            $sentence = Proof::sentence($text, $count->at)[1];
            $dryersToo = array_any($counts, fn (array $other) => $other[0] === $field && $other[2]->of === 'dryers' && Proof::sentence($text, $other[2]->at)[1] === $sentence);
            $right = $this->howMany($text, $count, $proof->sheet, $dryersToo);
            if ($right !== [] && ! in_array($count->value, $right, true) && ! ($count->value < $right[0] && $this->isJustUse($text, $count))) {
                $what = ['washers' => 'washers', 'dryers' => 'dryers', 'bays' => 'parking bays', 'sizes' => 'washer sizes'][$count->of] ?? 'machines';
                yield Spotted::mistake($field, $text, $count->at, $count->text,
                    "The page counts {$count->text} {$what}. The fact sheet says {$right[0]}.", (string) $right[0]);
            }
        }
    }

    /** @return iterable<Spotted> */
    private function times(Proof $proof): iterable
    {
        $sheet = $proof->sheet;
        foreach ($proof->each(NumberKind::Minutes) as [$field, $text, $time]) {
            $sentence = Proof::sentence($text, $time->at)[0];
            $drying = preg_match('/\bdr(?:y|ie[ds])|\bRM ?1\b(?![.,]?\d)/i', $sentence) === 1;
            $washing = preg_match('/\bwash/i', $sentence) === 1;
            // The only time that would be right here, when the sentence is about one of the two.
            $asked = $drying === $washing ? null : ($drying ? $sheet->dryerMinutes : $sheet->washMinutes);
            if (in_array($time->value, $asked === null ? [$sheet->washMinutes, $sheet->dryerMinutes] : [$asked], true)) {
                continue;
            }
            $isExact = preg_match('/\d/', $time->text) === 1 || $asked !== null && stripos($time->text, 'hour') === false;
            if ($isExact || $asked !== null && abs($time->value - $asked) > self::CLOSE_ENOUGH) {
                yield Spotted::mistake($field, $text, $time->at, $time->text, $drying
                    ? "The page says {$time->text}. RM 1 dries for {$sheet->dryerMinutes} minutes, and a wash takes {$sheet->washMinutes}."
                    : "The page says {$time->text}. A wash takes {$sheet->washMinutes} minutes.", $asked === null ? null : "{$asked} minutes");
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
        $after = substr($sentence, $count->end() - $start);

        return match (true) {
            preg_match('/^[^.;]*\b(?:side by side|at once|at the same time|together)\b/i', $after) === 1 => true,
            // "You can use three 15 kg washers for RM 9 a load."
            preg_match('/^[^,.;]*\bRM ?\d/i', $after) === 1 => false,
            // Nobody says that there is one dryer when there are eight. "One dryer has a cat on it."
            $count->value === 1 && strtolower($count->text) !== 'single' => preg_match('/\b(?:only|just)\b[^,;]{0,12}$/i', $before) !== 1,
            default => preg_match('/\b(?:there (?:are|is)|have|has|with|our|offers?|find|choose|choice|of|total|all|equipped)\b[^,;]{0,40}$|\bthe\s*$|^\s*$/i', $before) !== 1,
        };
    }

    /** @return list<int> the counts that would be right here, the likeliest first; none when it isn't clear what is counted */
    private function howMany(string $text, Number $count, FactSheet $sheet, bool $dryersToo): array
    {
        $each = array_column($sheet->washers, 'howMany');
        $washers = array_sum($each);

        switch ($count->of) {
            case 'dryers':
                return [$sheet->dryers];
            case 'bays':
                return [$sheet->parkingBays];
            case 'sizes':
                return [count($sheet->washers)];
            case 'washers':
                // "six 10 kg washers" counts one size, "twelve washers" all of them, "20 machines" the dryers too.
                $after = substr($text, $count->end());
                if (preg_match('/^\s+([\w-]+?)[\s-]?(?:kg|kilo)/i', $after, $size) === 1) {
                    $one = $sheet->washers[NumberReader::first($size[1])]['howMany'] ?? null;

                    return $one === null ? [] : [$one];
                }

                // "For drying, we have 7 machines": the machines are the dryers. But not in "9 machines, 11 dryers".
                $sentence = Proof::sentence($text, $count->at)[0];
                if (! $dryersToo && preg_match('/\bdry/i', $sentence) === 1 && preg_match('/\bwash/i', $sentence) !== 1) {
                    return [$sheet->dryers];
                }
                // One or two sizes among all of them: "four big washers", "the other nine".
                $some = preg_match('/\d\s?-?(?:kg|kilo)|\b(?:big|small|large|medium|middle)(?:er|est|-sized)?\b|\b(?:other|another|rest|remaining|more)\b/i', $sentence) === 1
                    ? [...$each, ...array_map(fn (int $one) => $washers - $one, $each)] : [];
                $machines = preg_match('/^\s+(?:(?!washers?\b)[\w-]+\s+){0,4}machines?\b/i', $after) === 1 ? [$washers + $sheet->dryers] : [];

                return [$washers, ...$machines, ...$some];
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
