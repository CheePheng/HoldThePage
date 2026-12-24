<?php

namespace App\Checking\Checks;

use App\Checking\Check;
use App\Checking\NumberKind;
use App\Checking\Proof;
use App\Checking\Spotted;
use App\Writing\FactSheet;

/** Every time of day must be the opening or the closing time. */
final class Hours implements Check
{
    public function look(Proof $proof): iterable
    {
        $sheet = $proof->sheet;
        $hours = FactSheet::clock($sheet->opensAt).' to '.FactSheet::clock($sheet->closesAt);

        foreach ($proof->each(NumberKind::AllDay) as [$field, $text, $said]) {
            if (! $sheet->openAllDay() && ! Proof::isDenied($text, $said->at, strlen($said->text))) {
                yield Spotted::mistake($field, $text, $said->at, $said->text,
                    "The page says “{$said->text}”. The shop is open {$hours}.");
            }
        }

        foreach ($proof->each(NumberKind::Clock) as [$field, $text, $time]) {
            if ($sheet->openAllDay()) {
                if ($time->value !== 1440) {
                    yield Spotted::mistake($field, $text, $time->at, $time->text, "The page says {$time->text}. The shop is open 24 hours.");
                }

                continue;
            }
            if ($time->value % 1440 === $sheet->opensAt % 1440 || $time->value % 1440 === $sheet->closesAt % 1440) {
                continue;
            }
            $right = $this->meant($text, $time->at, $time->value, $sheet);
            yield Spotted::mistake($field, $text, $time->at, $time->text,
                "The page says {$time->text}. The shop is open {$hours}.", FactSheet::clock($right));
        }
    }

    /** Whether a wrong time stands where the opening or the closing time should. */
    private function meant(string $text, int $at, int $value, FactSheet $sheet): int
    {
        [$sentence, $start] = Proof::sentence($text, $at);
        $before = substr($sentence, 0, $at - $start);
        if (preg_match('/\b(?:to|till|until|close[sd]?(?: at)?|–|-)\s*$/iu', $before) === 1) {
            return $sheet->closesAt;
        }
        if (preg_match('/\b(?:from|opens?(?: at)?|between|at)\s*$/i', $before) === 1) {
            return $sheet->opensAt;
        }

        return abs($value - $sheet->opensAt) < abs($value - $sheet->closesAt) ? $sheet->opensAt : $sheet->closesAt;
    }
}
