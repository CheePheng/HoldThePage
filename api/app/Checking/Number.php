<?php

namespace App\Checking;

/** One number in a text: what it says, where, and what it means (sen, minutes after midnight, kg, minutes or a count). */
final readonly class Number
{
    public function __construct(
        public NumberKind $kind,
        public string $text,
        public int $at,
        public int $value,
        /** What a count counts: washers, dryers, bays or sizes. */
        public ?string $of = null,
    ) {}

    public function end(): int
    {
        return $this->at + strlen($this->text);
    }
}
