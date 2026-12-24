<?php

namespace App\Checking;

use App\Enums\Level;

/** Something a check noticed, with its place in the text. */
final readonly class Spotted
{
    private function __construct(
        public Level $level,
        public string $field,
        public int $at,
        public int $length,
        public ?string $said,
        public ?string $shouldBe,
        public string $message,
        public int $points,
        public string $check = '',
    ) {}

    /** Keeps the page off the website. */
    public static function mistake(string $field, string $text, int $at, string $said, string $message, ?string $shouldBe = null): self
    {
        return new self(Level::Mistake, $field, mb_strlen(substr($text, 0, $at)), mb_strlen($said), $said, $shouldBe, $message, 30);
    }

    /** Costs points, and enough of them hold the page too. */
    public static function remark(string $field, string $text, int $at, string $said, string $message, int $points = 5): self
    {
        return new self(Level::Remark, $field, mb_strlen(substr($text, 0, $at)), mb_strlen($said), $said, null, $message, $points);
    }

    public function by(string $check): self
    {
        return new self($this->level, $this->field, $this->at, $this->length, $this->said, $this->shouldBe, $this->message, $this->points, $check);
    }

    public function overlaps(self $other): bool
    {
        return $this->field === $other->field && $this->length > 0 && $other->length > 0
            && $this->at < $other->at + $other->length && $other->at < $this->at + $this->length;
    }
}
