<?php

namespace App\Checking;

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
                // The checks run from exact to vague, so the first one to mark a word keeps it.
                foreach ($spotted as $earlier) {
                    if ($earlier->overlaps($spot)) {
                        continue 2;
                    }
                }
                $spotted[] = $spot->by($name);
            }
        }

        return new Verdict($spotted, $this->passScore);
    }
}
