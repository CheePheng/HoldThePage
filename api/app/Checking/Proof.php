<?php

namespace App\Checking;

use App\Writing\FactSheet;
use App\Writing\PageCopy;

/** A draft laid out for checking, beside the facts it has to agree with. */
final class Proof
{
    /** @var array<string, list<Number>>|null */
    private ?array $numbers = null;

    public function __construct(
        public readonly PageCopy $copy,
        public readonly FactSheet $sheet,
        public readonly int $pageId = 0,
    ) {}

    /** @return array<string, list<Number>> by field */
    public function numbers(): array
    {
        return $this->numbers ??= array_map(NumberReader::read(...), $this->copy->fields());
    }

    /**
     * Every number of these kinds.
     *
     * @return iterable<array{string, string, Number}> field, its text, the number
     */
    public function each(NumberKind ...$kinds): iterable
    {
        $fields = $this->copy->fields();
        foreach ($this->numbers() as $field => $numbers) {
            foreach ($numbers as $number) {
                if (in_array($number->kind, $kinds, true)) {
                    yield [$field, $fields[$field], $number];
                }
            }
        }
    }

    /**
     * Every match of a pattern, field by field.
     *
     * @return iterable<array{string, string, string, int}> field, its text, what matched, where it starts
     */
    public function find(string $pattern): iterable
    {
        foreach ($this->copy->fields() as $field => $text) {
            preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE);
            foreach ($matches[0] as [$said, $at]) {
                yield [$field, $text, $said, $at];
            }
        }
    }

    /**
     * The sentence around a position.
     *
     * @return array{string, int} the sentence and where it starts
     */
    public static function sentence(string $text, int $at): array
    {
        $start = 0;
        preg_match_all('/[.!?]["’”)]?\s+(?=["“‘(]?[A-Z0-9])/u', $text, $ends, PREG_OFFSET_CAPTURE);
        foreach ($ends[0] as [$gap, $where]) {
            $next = $where + strlen($gap);
            if ($next > $at) {
                return [substr($text, $start, $next - $start), $start];
            }
            $start = $next;
        }

        return [substr($text, $start), $start];
    }

    /** Whether the words just before say no: "there is no Wi-Fi", "we don’t iron". */
    public static function isDenied(string $text, int $at, int $length = 0): bool
    {
        [$sentence, $start] = self::sentence($text, $at);
        $before = substr($sentence, 0, $at - $start);
        $after = substr($sentence, $at - $start + $length);

        return preg_match('/(?:\b(?:no|not|nor|without|never|neither|cannot)\b|n[’\']t\b)[^,;:]{0,60}$/iu', $before) === 1
            || preg_match('/^[^,;:.]{0,40}(?:\b(?:not|unavailable)\b|n[’\']t\b)/iu', $after) === 1;
    }
}
