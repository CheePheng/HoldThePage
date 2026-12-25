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

    /** Words that start another thought, where a "no" ends: "we have no Wi-Fi, but there is a cat". */
    private const string NEXT_THOUGHT = 'but|because|so|although|though|while|if|when|then|where|we|you|they|it|he|she|there|which|that|just|leave|bring';

    /** A "no" in front of these takes nothing away: "no charge for parking", "not only coins", "don’t forget our ironing". */
    private const string NO_HARM = 'only|just|time|like|(?:get|be) bored|charge|costs?|fees?|extra|need|doubt|problem|matter|longer|reason|forget|worry|miss|hesitate';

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

    /** The answer to the question in this field, or the question to the answer. Empty for every other field. */
    public function otherHalf(string $field): string
    {
        return preg_match('/^questions\.(\d+)\.(question|answer)$/', $field, $match) === 1
            ? $this->copy->questions[(int) $match[1]][$match[2] === 'question' ? 'answer' : 'question'] : '';
    }

    /** A question claims nothing by itself: "Are you open 24 hours?" is fine, as long as the answer isn't "Yes". */
    public function isOnlyAsked(string $field): bool
    {
        return str_ends_with($field, '.question')
            && preg_match('/^(?:is|are|am|do|does|can|could|will|may|should|must|what if)\b/i', $this->copy->fields()[$field]) === 1
            && preg_match('/^(?:yes(?!, but)|of course|sure|certainly)\b/i', $this->otherHalf($field)) !== 1;
    }

    /** Whether the sentence is the manager's own story: a cat that lies down on ironed shirts is no ironing service. */
    public function retells(string $text, int $at): bool
    {
        [$sentence] = self::sentence($text, $at);

        return preg_match('/\b(?:s?he|him|hers?|his|cat|'.preg_quote($this->sheet->catName, '/').')\b/iu', $sentence) === 1 && count($this->ownWords($sentence)) >= 2;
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

    /**
     * The rest of the sentence on both sides of a phrase.
     *
     * @return array{string, string}
     */
    public static function around(string $text, int $at, int $length): array
    {
        [$sentence, $start] = self::sentence($text, $at);

        return [substr($sentence, 0, $at - $start), substr($sentence, $at - $start + $length)];
    }

    /**
     * Whether a "no" takes this away: "there is no Wi-Fi", "no parking, Wi-Fi or ironing", "cards aren’t accepted", "Wi-Fi? None",
     * "what we don’t have: Wi-Fi and parking". But not in "no charge for Wi-Fi", or in "if you have no coins you can use a card".
     */
    public static function isDenied(string $text, int $at, int $length = 0): bool
    {
        [$sentence, $start] = self::sentence($text, $at);
        [$before, $after] = self::around($text, $at, $length);
        if (preg_match('/^[^,;:.?]{0,40}(?:(?:\bnot|n[’\']t)\b(?! (?:an? )?(?:problem|issue|only))|\b(?:unavailable|no use|lack)\b)|^\s*[:–-]\s*(?:none|no)\b/iu', $after) === 1
            || preg_match('/^\?\s+(?:no|none|not|never|sorry|there (?:is|are) (?:no|none))\b/i', substr($text, $at + $length)) === 1
            || preg_match('/\b(?:what \w+ (?:don|won|doesn)[’\']t (?:have|find|offer|get)|missing)\b[^.;:]*:[^.;:]*$/iu', $before) === 1) {
            return true;
        }

        $word = '(?!(?:'.self::NEXT_THOUGHT.')\b)[\w’\'&-]+';
        preg_match_all('/(?:(?<!why )\b(?:no|not|nor|without|never|neither|cannot)\b|n[’\']t\b)(?! (?:'.self::NO_HARM.')\b)'
            ."(?: {$word}){0,8}(?:(?:, {$word}(?: {$word})?)*,? (?:or|nor|and)(?: {$word}){1,3})?/iu", $sentence, $denials, PREG_OFFSET_CAPTURE);

        return array_any($denials[0], fn (array $denial) => $denial[1] < $at - $start && $at - $start < $denial[1] + strlen($denial[0]));
    }
}
