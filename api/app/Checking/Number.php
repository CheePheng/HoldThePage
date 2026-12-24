<?php

namespace App\Checking;

/** One number in a text: what it says, where, and what it means (sen, minutes after midnight, kg, minutes or a count). */
final readonly class Number
{
    /** For a time of day that may be in the morning or in the evening. */
    public const string EITHER_HALF = 'either half of the day';

    public function __construct(
        public NumberKind $kind,
        public string $text,
        public int $at,
        public int $value,
        /** What a count counts: washers, dryers, bays or sizes. For a time of day, whether we know which half of the day. */
        public ?string $of = null,
    ) {}

    public function end(): int
    {
        return $this->at + strlen($this->text);
    }
}
