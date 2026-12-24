<?php

namespace App\Checking;

use App\Writing\FactSheet;
use App\Writing\PageCopy;

/** A draft laid out for checking, beside the facts it has to agree with. */
final class Proof
{
    /** Words in a manager's line that say nothing about it. */
    private const string SMALL_WORDS = '/^(?:that|this|with|when|them|they|your|yours|from|here|there|before|after|never|always|means|every|everybody|somebody|anybody'
        .'|nobody|have|been|just|very|into|over|than|then|what|where|whom|even|else|does|will|would|could|only|most|half)$/';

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
     * The words of the manager's own line that a text uses, whatever their ending.
     *
     * @return list<string> their first four letters
     */
    public function ownWords(string $text): array
    {
        preg_match_all('/\p{L}{4,}/u', mb_strtolower((string) $this->sheet->more), $words);
        $own = array_filter($words[0], fn (string $word) => $word !== mb_strtolower($this->sheet->catName) && preg_match(self::SMALL_WORDS, $word) !== 1);
        $text = mb_strtolower($text);

        return array_values(array_unique(array_filter(array_map(fn (string $word) => mb_substr($word, 0, 4), $own), fn (string $stem) => str_contains($text, $stem))));
    }

    /** Whether the sentence is the manager's own story: a cat that lies down on ironed shirts is no ironing service. */
    public function retells(string $text, int $at): bool
    {
        [$sentence] = self::sentence($text, $at);

        return preg_match('/\b(?:s?he|him|hers?|his|'.preg_quote($this->sheet->catName, '/').')\b/iu', $sentence) === 1 && count($this->ownWords($sentence)) >= 2;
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
