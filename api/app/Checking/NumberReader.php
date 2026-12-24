<?php

namespace App\Checking;

/** Finds every number in a sentence and works out what kind it is, so that "6" in "6 am" is never compared with "6 dryers". */
final class NumberReader
{
    private const array WORDS = [
        'one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6, 'seven' => 7, 'eight' => 8, 'nine' => 9,
        'ten' => 10, 'eleven' => 11, 'twelve' => 12, 'thirteen' => 13, 'fourteen' => 14, 'fifteen' => 15, 'sixteen' => 16,
        'seventeen' => 17, 'eighteen' => 18, 'nineteen' => 19, 'twenty' => 20, 'thirty' => 30, 'forty' => 40, 'sixty' => 60,
        'dozen' => 12,
    ];

    private const array COUNTED = [
        'dryers' => 'dryers?|drying machines?|tumble dryers?',
        'bays' => '(?:car ?)?park(?:ing)? (?:bays?|spots?|spaces?|lots?)|bays?',
        'sizes' => '(?:washer |machine |load )?sizes',
        'washers' => 'washers?|washing machines?|machines?',
    ];

    /** @return list<Number> in the order they appear */
    public static function read(string $text): array
    {
        preg_match_all(self::pattern(), $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        $numbers = [];
        foreach ($matches as $match) {
            foreach (NumberKind::cases() as $kind) {
                [$said, $at] = $match[$kind->value] ?? ['', -1];
                if ($at >= 0 && $said !== '') {
                    $numbers[] = new Number(
                        $kind, $said, $at, self::value($kind, $said),
                        $kind === NumberKind::Count ? self::counted($text, $at + strlen($said)) : null,
                    );
                    break;
                }
            }
        }

        return $numbers;
    }

    private static function value(NumberKind $kind, string $said): int
    {
        $said = strtolower($said);

        return match ($kind) {
            NumberKind::Phone => (int) preg_replace('/\D/', '', $said),
            NumberKind::Money => self::sen($said),
            NumberKind::Clock => self::minutes($said),
            NumberKind::Minutes => match (true) {
                str_contains($said, 'half') => 30,
                str_contains($said, 'hour') => 60 * self::first($said, 1),
                default => self::first($said),
            },
            NumberKind::AllDay => 0,
            default => self::first($said),
        };
    }

    private static function sen(string $said): int
    {
        preg_match('/\d+(?:[.,]\d{1,2})?/', $said, $match);
        $amount = (float) str_replace(',', '.', $match[0] ?? '0');

        return (int) round(str_contains($said, 'sen') ? $amount : $amount * 100);
    }

    private static function minutes(string $said): int
    {
        if (str_contains($said, 'midnight')) {
            return 1440;
        }
        if (str_contains($said, 'noon') || str_contains($said, 'midday')) {
            return 720;
        }
        preg_match('/(\d{1,2})(?:[.:](\d{2}))?/', $said, $match);
        $hour = (int) ($match[1] ?? 0);
        $minute = (int) ($match[2] ?? 0);
        if (preg_match('/[ap]\.?m/', $said) === 1) {
            $hour = $hour % 12 + (preg_match('/p\.?m/', $said) === 1 ? 12 : 0);
        }

        return $hour === 24 ? 1440 : $hour * 60 + $minute;
    }

    private static function first(string $said, int $otherwise = 0): int
    {
        if (preg_match('/\d+/', $said, $match) === 1) {
            return (int) $match[0];
        }
        foreach (self::WORDS as $word => $value) {
            if (preg_match("/\\b{$word}\\b/", $said) === 1) {
                return $value;
            }
        }

        return $otherwise;
    }

    private static function counted(string $text, int $after): ?string
    {
        $best = null;
        $where = PHP_INT_MAX;
        foreach (self::COUNTED as $what => $words) {
            if (preg_match("/\\b(?:{$words})\\b/i", $text, $match, PREG_OFFSET_CAPTURE, $after) === 1 && $match[0][1] < $where) {
                [$best, $where] = [$what, $match[0][1]];
            }
        }

        return $best;
    }

    private static function pattern(): string
    {
        static $pattern = null;
        $words = implode('|', array_keys(self::WORDS));
        $number = "(?:\\d+|{$words})";
        $counted = implode('|', self::COUNTED);

        return $pattern ??= '~'.implode('|', [
            '(?<phone>\b0\d{1,2}[\s-]?\d{3,4}[\s-]?\d{4}\b)',
            '(?<money>\bRM\s?\d+(?:[.,]\d{1,2})?|\b\d+(?:\.\d{1,2})?\s?ringgit\b|\b\d+\s?sen\b)',
            '(?<allday>\b24\s?/\s?7\b|\b(?:24|twenty-four)[\s-]?hours?\b|\bround[\s-]the[\s-]clock\b|\bday (?:and|or) night\b|\bnever closes?\b|\ball night\b)',
            '(?<clock>\b\d{1,2}(?:[.:]\d{2})?\s?(?:am|pm|a\.m\.|p\.m\.)(?!\w)|\b\d{1,2}:\d{2}\b|\bmidnight\b|\bnoon\b|\bmidday\b)',
            // "10, 15 and 25 kg": the first two are weights as well.
            '(?<weight>\b\d+(?:\.\d+)?[\s-]?(?:kg|kilos?|kilograms?)\b|\b\d+(?=(?:\s?,\s?\d+)*\s?,?\s?(?:and|or|&|to|-)\s?\d+[\s-]?(?:kg|kilo)))',
            "(?<minutes>\\b{$number}[\\s-]?(?:minutes?|mins?)\\b|\\bhalf[\\s-]an[\\s-]hour\\b|\\bhalf[\\s-]hour\\b|\\b(?:{$number}|an)[\\s-]?hours?\\b)",
            '(?<percent>\b\d+(?:\.\d+)?\s?(?:%|per ?cent\b))',
            '(?<everyday>\b(?:7|seven)[\s-]days?(?: a week)?\b|\b365 days\b)',
            '(?<house>\b\d+[A-Za-z]?(?=,?\s+Jalan\b))',
            "(?<count>\\b{$number}\\b(?=\\s+(?:[\\w-]+\\s+){0,4}?(?:{$counted})\\b))",
            '(?<other>\b\d+(?:[.,]\d+)?\b)',
        ]).'~iu';
    }
}
