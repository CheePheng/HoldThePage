<?php

namespace Tests\Support;

use Fiber;

/** Workers and people at the same time, in one process: each is a fiber, and only goes on when the test says so. */
final class Crew
{
    /** Whose turn it is. */
    public ?string $who = null;

    /** @var array<string, Fiber> by name */
    private array $fibers = [];

    /** @var array<string, int> by name: until when somebody rests or is frozen */
    private array $still = [];

    /** @var list<Fiber> */
    private array $killed = [];

    private bool $isOver = false;

    /** Somebody who does the same thing again and again, and rests for some seconds in between. */
    public function enter(string $name, int $rest, callable $does): void
    {
        $this->fibers[$name] = new Fiber(function () use ($rest, $does): void {
            while (! $this->isOver) {
                $does();
                $this->pause($rest);
            }
        });
    }

    /** Whoever comes by here stops, and the test decides who goes on. */
    public function pause(int $rest = 0): void
    {
        if (! $this->isOver && Fiber::getCurrent() !== null) {
            Fiber::suspend($rest);
        }
    }

    /** Until the next pause. */
    public function goOn(string $name): void
    {
        $this->who = $name;
        $fiber = $this->fibers[$name];
        $rest = $fiber->isStarted() ? $fiber->resume() : $fiber->start();
        $this->freeze($name, (int) $rest);
        $this->who = null;
    }

    public function freeze(string $name, int $seconds): void
    {
        $this->still[$name] = now()->getTimestamp() + $seconds;
    }

    public function wakeAll(): void
    {
        $this->still = [];
    }

    /** It never goes on, wherever it is. */
    public function kill(string $name): void
    {
        $this->killed[] = $this->fibers[$name];
        unset($this->fibers[$name]);
    }

    /** @return list<string> */
    public function all(): array
    {
        return array_keys($this->fibers);
    }

    /** @return list<string> */
    public function awake(): array
    {
        $now = now()->getTimestamp();

        return array_values(array_filter($this->all(), fn (string $name) => ($this->still[$name] ?? 0) <= $now));
    }

    /**
     * Everybody goes on to the end without another pause, and so do the killed ones. A fiber that is thrown away in the middle still
     * runs its "finally" blocks, but after PHPUnit's result, and that ends in a "Fatal error".
     */
    public function finish(): void
    {
        $this->isOver = true;
        foreach ([...$this->killed, ...array_values($this->fibers)] as $fiber) {
            if ($fiber->isSuspended()) {
                $fiber->resume();
            }
        }
    }
}
