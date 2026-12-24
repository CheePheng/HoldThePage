<?php

namespace App\Checking;

use App\Enums\Level;

final readonly class Verdict
{
    public int $score;

    /** @param list<Spotted> $spotted */
    public function __construct(public array $spotted, private int $passScore)
    {
        $this->score = max(0, 100 - array_sum(array_map(fn (Spotted $spot) => $spot->points, $spotted)));
    }

    public function passes(): bool
    {
        return $this->mistakes() === [] && $this->score >= $this->passScore;
    }

    /** @return list<Spotted> */
    public function mistakes(): array
    {
        return array_values(array_filter($this->spotted, fn (Spotted $spot) => $spot->level === Level::Mistake));
    }

    /** One line for the list of held pages. */
    public function summary(): string
    {
        $mistakes = $this->mistakes();
        if ($mistakes === []) {
            return "Reads poorly ({$this->score} of 100)";
        }
        $more = count($mistakes) - 1;

        return mb_strimwidth($mistakes[0]->message, 0, 150, '…').($more > 0 ? " And {$more} more." : '');
    }

    /** @return list<array<string, mixed>> */
    public function rows(): array
    {
        return array_map(fn (Spotted $spot) => [
            'check' => $spot->check,
            'level' => $spot->level,
            'field' => $spot->field,
            'at' => $spot->at,
            'length' => $spot->length,
            'said' => $spot->said === null ? null : mb_substr($spot->said, 0, 200),
            'should_be' => $spot->shouldBe,
            'message' => mb_substr($spot->message, 0, 300),
        ], $this->spotted);
    }
}
