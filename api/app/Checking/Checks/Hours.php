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

    private const string FREE_DAY = '(?:'.self::DAY.'|(?:public )?holidays|(?:the )?weekends?)';

    /** "closed on Fridays", "Monday to Saturday", "except public holidays", "only on weekdays". */
    private const string SHORT_WEEK = '/\bclosed (?:on |every |for )?(?:'.self::DAY.'(?:(?:,| and| or) '.self::DAY.')*|(?:all )?(?:public )?holidays|weekends?)\b'
        .'|\b(?:except|but not|not) (?:on |for |at )?(?:'.self::DAY.'|(?:public )?holidays|weekends?)\b|\b'.self::DAY.'(?: to | through | till | until |\s?[–-]\s?)'.self::DAY.'\b'
        .'|\b(?:four|five|six|[456]) days a week\b|\bweek(?:days|ends) only\b|\b(?:only |open )?(?:on|at) (?:the )?week(?:days|ends?)\b|\b(?:open|only) week(?:days|ends)\b/iu';

    /** "We are not open on Sundays", "on public holidays we stay closed", "Sunday is our rest day". */
    private const string DAY_OFF = '/(?:\bnot|n[’\']t) open (?:on |at |for )?'.self::FREE_DAY.'\b|\b'.self::FREE_DAY.'\b(?:,| we| it| the shop| are| is| stays?| remains?){1,4} (?:closed|shut)\b'
        .'|\bour (?:day off|rest day)\b|\btake a break on '.self::FREE_DAY.'\b|\bevery day but '.self::DAY.'\b|\bon working days\b/iu';

    /** "Open 16 hours a day": how long the day is, and not how long a wash takes. */
    public const string PER_DAY = '/^ (?:a|per|each|every) day\b/i';

    public function look(Proof $proof): iterable
    {
        yield from $this->week($proof);
        yield from $this->nights($proof);
        yield from $this->length($proof);
        yield from $this->clock($proof);
    }

    private function hours(FactSheet $sheet): string
    {
        return $sheet->openAllDay() ? '24 hours' : FactSheet::clock($sheet->opensAt).' to '.FactSheet::clock($sheet->closesAt);
    }

    /** @return iterable<Spotted> */
    private function week(Proof $proof): iterable
    {
        foreach ($proof->find(self::SHORT_WEEK) as [$field, $text, $said, $at]) {
            if (! $this->isWholeWeek($proof, $field, $text, $said, $at)) {
                yield Spotted::mistake($field, $text, $at, $said, "The page says “{$said}”. The shop is open every day.");
            }
        }
        foreach ($proof->find(self::DAY_OFF) as [$field, $text, $said, $at]) {
            if (! $proof->isOnlyAsked($field) && ! Proof::isDenied($text, $at, strlen($said))) {
                yield Spotted::mistake($field, $text, $at, $said, "The page says “{$said}”. The shop is open every day.");
            }
        }
    }

    /** Words like these are fine as long as no day is left out: "are you open on weekends?", "weekdays and weekends", "not only on weekdays". */
    private function isWholeWeek(Proof $proof, string $field, string $text, string $said, int $at): bool
    {
        [$before, $after] = Proof::around($text, $at, strlen($said));
        $sentence = $before.$said.$after;
        $leavesOut = preg_match('/^(?:closed|except|but not|not)\b/i', $said) === 1;

        return match (true) {
            str_ends_with($field, '.question') => preg_match('/^closed\b|\bonly\b/i', $said) !== 1 || $proof->isOnlyAsked($field),
            preg_match('/^(?:Mon.*Sundays?|Sun.*Saturdays?)$/iu', $said) === 1, preg_match('/\bnot (?:just |only )?$/i', $before) === 1 => true,
            Proof::isDenied($text, $at) && preg_match('/^(?:but )?not\b/i', $said) !== 1 => true,
            ! $leavesOut && preg_match('/\bweekdays\b.*\bweekends?\b|\bweekends?\b.*\bweekdays\b/i', $sentence) === 1 => true,
            // "We are open on weekends too", "come on weekends or after work"
            default => preg_match('/\b(?:on|at) (?:the )?week/i', $said) === 1 && preg_match('/\bonly\b/i', $said.$after) !== 1
                && (preg_match('/\b(?:too|also|as well|even|including|same)\b/i', $sentence) === 1 || preg_match('/^(?:on|at)\b/i', $said) === 1 && str_starts_with($after, ' or ')),
        };
    }

    /**
     * Open all night, or not.
     *
     * @return iterable<Spotted>
     */
    private function nights(Proof $proof): iterable
    {
        $always = $proof->sheet->openAllDay();
        foreach ($proof->each(NumberKind::AllDay) as [$field, $text, $said]) {
            if (! $always && $proof->isOnlyAsked($field)) {
                continue;
            }
            if ($always === Proof::isDenied($text, $said->at, strlen($said->text))) {
                yield Spotted::mistake($field, $text, $said->at, $said->text, $always
                    ? 'The page says that it isn’t open 24 hours. This shop is.'
                    : "The page says “{$said->text}”. The shop is open {$this->hours($proof->sheet)}.");
            }
        }
        foreach ($always ? $proof->find('/\bat night[^.;,]{0,20}\bclosed\b|\bclosed (?:at|during the) night\b/i') : [] as [$field, $text, $said, $at]) {
            if (! $proof->isOnlyAsked($field) && ! Proof::isDenied($text, $at)) {
                yield Spotted::mistake($field, $text, $at, $said, "The page says “{$said}”. The shop is open 24 hours.");
            }
        }
    }

    /**
     * "Open 16 hours a day."
     *
     * @return iterable<Spotted>
     */
    private function length(Proof $proof): iterable
    {
        $sheet = $proof->sheet;
        $open = $sheet->openAllDay() ? 1440 : $sheet->closesAt - $sheet->opensAt;
        foreach ($proof->each(NumberKind::Minutes) as [$field, $text, $long]) {
            if (preg_match(self::PER_DAY, substr($text, $long->end())) === 1 && $long->value !== $open) {
                yield Spotted::mistake($field, $text, $long->at, $long->text, "The page says {$long->text} a day. The shop is open {$this->hours($sheet)}.");
            }
        }
    }

    /** @return iterable<Spotted> */
    private function clock(Proof $proof): iterable
    {
        $sheet = $proof->sheet;
        foreach ($proof->each(NumberKind::Clock) as [$field, $text, $time]) {
            if ($proof->isOnlyAsked($field)) {
                continue;
            }
            [$before, $after] = Proof::around($text, $time->at, strlen($time->text));
            // "It isn’t open from 11 pm to 6 am": the two times stand the other way round there.
            $asked = Proof::isDenied($text, $time->at) ? null : $this->asked($before);

            if ($sheet->openAllDay()) {
                // It is right to say "at 3 am", but not that the shop opens or closes then.
                if ($asked !== null || $this->isRange($before, $after) || $this->isAnswerToWhen($proof, $field, $before)) {
                    yield Spotted::mistake($field, $text, $time->at, $time->text, "The page says {$time->text}. The shop is open 24 hours.");
                }
            } elseif (! $this->isOneOf($time, $asked === null ? [$sheet->opensAt, $sheet->closesAt] : [$asked === 'opens' ? $sheet->opensAt : $sheet->closesAt])
                && ! ($asked === null && $this->isWithin($time, $sheet, $field, $before.$after))) {
                yield Spotted::mistake($field, $text, $time->at, $time->text,
                    "The page says {$time->text}. The shop is open {$this->hours($sheet)}.", FactSheet::clock($this->meant($before, $time->value, $sheet)));
            }
        }
    }

    /** "From 6 am to 11 pm", "between 6 am and 11 pm", "we are here until 11 pm": either end of it. */
    private function isRange(string $before, string $after): bool
    {
        return preg_match('/\b(?:from|between|we(?: are|[’\']re)(?: \w+)? (?:until|till))\s*$|(?:\d|[ap]\.?m\.?|midnight|noon)\s*(?:to|till|until|and|–|-)\s*$/iu', $before) === 1
            || preg_match('/^\s*(?:to|till|until|–|-)\s*(?:\d|midnight|noon)/iu', $after) === 1;
    }

    /** "What time do you close?" "At 11 pm." */
    private function isAnswerToWhen(Proof $proof, string $field, string $before): bool
    {
        return str_ends_with($field, '.answer') && preg_match('/^(?:at|from|until|around)?\s*$/i', $before) === 1
            && preg_match('/\b(?:open|close|hours)\b/i', $proof->otherHalf($field)) === 1;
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
            // "Open from", "the doors open at", "do you open at", but not "we are open at 3 am as well".
            preg_match('/\bopen(?:s|ed|ing)?(?: [\w,]+){0,4} (?:from|between)\s*$|\b(?:opens|opened|opening|(?:doors|we|do you) open|open daily)(?: [\w,]+){0,4} at\s*$/i', $before) === 1 => 'opens',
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
