<?php

namespace App\Checking\Checks;

use App\Checking\Check;
use App\Checking\Number;
use App\Checking\NumberKind;
use App\Checking\Proof;
use App\Checking\Spotted;
use App\Writing\FactSheet;

/** Every time of day must be the opening or the closing time, in its own place, and every shop is open every day. */
final class Hours implements Check
{
    private const string DAY = '(?:Mon|Tues|Wednes|Thurs|Fri|Satur|Sun)days?';

    /** "closed on Fridays", "Monday to Saturday", "except public holidays". */
    private const string SHORT_WEEK = '/\bclosed (?:on |every |for )?(?:'.self::DAY.'(?:(?:,| and| or) '.self::DAY.')*|(?:all )?(?:public )?holidays|weekends?)\b'
        .'|\b(?:except|but not|not) (?:on |for |at )?(?:'.self::DAY.'|(?:public )?holidays|weekends?)\b|\b'.self::DAY.'(?: to | through | till | until |\s?[–-]\s?)'.self::DAY.'\b'
        .'|\b(?:four|five|six|[456]) days a week\b|\bweek(?:days|ends) only\b|\b(?:only |open )?(?:on|at) (?:the )?week(?:days|ends?)\b|\b(?:open|only) week(?:days|ends)\b/iu';

    public function look(Proof $proof): iterable
    {
        $sheet = $proof->sheet;
        $hours = $sheet->openAllDay() ? '24 hours' : FactSheet::clock($sheet->opensAt).' to '.FactSheet::clock($sheet->closesAt);

        foreach ($proof->find(self::SHORT_WEEK) as [$field, $text, $said, $at]) {
            $fine = preg_match('/^Mon.*Sundays?$/iu', $said) === 1 || Proof::isDenied($text, $at) && preg_match('/^(?:but )?not\b/i', $said) !== 1
                // "We are open on weekends too."
                || preg_match('/\b(?:on|at) (?:the )?week/i', $said) === 1 && preg_match('/\b(?:too|also|as well|even|including)\b/i', Proof::sentence($text, $at)[0]) === 1;
            if (! $fine) {
                yield Spotted::mistake($field, $text, $at, $said, "The page says “{$said}”. The shop is open every day.");
            }
        }

        foreach ($proof->each(NumberKind::AllDay) as [$field, $text, $said]) {
            if ($sheet->openAllDay() === Proof::isDenied($text, $said->at, strlen($said->text))) {
                yield Spotted::mistake($field, $text, $said->at, $said->text, $sheet->openAllDay()
                    ? 'The page says that it isn’t open 24 hours. This shop is.'
                    : "The page says “{$said->text}”. The shop is open {$hours}.");
            }
        }

        foreach ($proof->each(NumberKind::Clock) as [$field, $text, $time]) {
            [$sentence, $start] = Proof::sentence($text, $time->at);
            $before = substr($sentence, 0, $time->at - $start);
            $asked = $this->asked($before);

            if ($sheet->openAllDay()) {
                // It is right to say "at 3 am", but not that the shop closes then.
                if ($asked !== null) {
                    yield Spotted::mistake($field, $text, $time->at, $time->text, "The page says {$time->text}. The shop is open 24 hours.");
                }
            } elseif (! $this->isOneOf($time, $asked === null ? [$sheet->opensAt, $sheet->closesAt] : [$asked === 'opens' ? $sheet->opensAt : $sheet->closesAt])
                && ! $this->isWithin($time, $sheet, $field, $sentence)) {
                yield Spotted::mistake($field, $text, $time->at, $time->text,
                    "The page says {$time->text}. The shop is open {$hours}.", FactSheet::clock($this->meant($before, $time->value, $sheet)));
            }
        }
    }

    /** @param list<int> $right */
    private function isOneOf(Number $time, array $right): bool
    {
        $round = $time->of === Number::EITHER_HALF ? 720 : 1440;

        return array_any($right, fn (int $minutes) => ($time->value - $minutes) % $round === 0);
    }

    /** "Are you open at 9 pm?" and "at 9 am it is already open" name a time without calling it the opening time. */
    private function isWithin(Number $time, FactSheet $sheet, string $field, string $sentence): bool
    {
        return $time->value > $sheet->opensAt && $time->value < $sheet->closesAt
            && (str_ends_with($field, '.question') || preg_match('/\b(?:already|still) open\b/i', $sentence) === 1);
    }

    /** Which time has to stand here, when the words before leave no doubt: "opens at", "open until". */
    private function asked(string $before): ?string
    {
        return match (true) {
            preg_match('/\bclosed\b/i', $before) === 1 => null,
            preg_match('/\b(?:close[sd]?|closing|shuts?|locks?)(?: \w+){0,2} at\s*$|\bopen\b[^.;]*(?:\b(?:to|till|until)|–|-)\s*$/iu', $before) === 1 => 'closes',
            // "Open from", "the doors open at", but not "we are open at 3 am as well".
            preg_match('/\bopen(?:s|ed|ing)?(?: [\w,]+){0,4} (?:from|between)\s*$|\b(?:opens|opened|opening|doors open)(?: [\w,]+){0,4} at\s*$/i', $before) === 1 => 'opens',
            default => null,
        };
    }

    /** Whether a wrong time stands where the opening or the closing time should. */
    private function meant(string $before, int $value, FactSheet $sheet): int
    {
        if (preg_match('/\b(?:to|till|until|close[sd]?(?: at)?|–|-)\s*$/iu', $before) === 1) {
            return $sheet->closesAt;
        }
        if (preg_match('/\b(?:from|opens?(?: at)?|between|at)\s*$/i', $before) === 1) {
            return $sheet->opensAt;
        }

        return abs($value - $sheet->opensAt) < abs($value - $sheet->closesAt) ? $sheet->opensAt : $sheet->closesAt;
    }
}
