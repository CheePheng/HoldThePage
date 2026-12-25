<?php

namespace App\Checking;

use App\Enums\Level;

/** Runs every check over a draft and adds up what they found. */
final readonly class Checker
{
    /** @param iterable<string, Check> $checks by name */
    public function __construct(private iterable $checks, private int $passScore) {}

    public function check(Proof $proof): Verdict
    {
        $spotted = [];
        foreach ($this->checks as $name => $check) {
            foreach ($check->look($proof) as $spot) {
                // The checks run from exact to vague, so the first one to mark a word keeps it. But a remark gives way to a mistake:
                // a copy is marked with its whole intro, and one word of praise in there must not hide it.
                $there = array_filter($spotted, fn (Spotted $earlier) => $earlier->overlaps($spot));
                if (array_all($there, fn (Spotted $earlier) => $earlier->level === Level::Remark && $spot->level === Level::Mistake)) {
                    $spotted = [...array_diff_key($spotted, $there), $spot->by($name)];
                }
            }
        }

        return new Verdict($spotted, $this->passScore);
    }
}
