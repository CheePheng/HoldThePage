<?php

namespace App\Enums;

/**
 * Where a page is. Four steps need a worker (write, check, draw, publish), and each has a waiting state before it.
 */
enum PageStatus: string
{
    case New = 'new';
    case Waiting = 'waiting';
    case Writing = 'writing';
    case Written = 'written';
    case Checking = 'checking';
    case Held = 'held';
    case Approved = 'approved';
    case Drawing = 'drawing';
    case Drawn = 'drawn';
    case Publishing = 'publishing';
    case Live = 'live';

    /**
     * The states a worker may take a page from to do this step. The step itself is one of them: when a worker dies in the
     * middle, the next one finds the page still marked as being worked on.
     *
     * @return list<self>
     */
    public function takenFrom(): array
    {
        return match ($this) {
            self::Writing => [self::Waiting, self::Writing],
            self::Checking => [self::Written, self::Checking],
            self::Drawing => [self::Approved, self::Drawing],
            self::Publishing => [self::Drawn, self::Publishing],
            default => [],
        };
    }

    /** The waiting state a page returns to when its step couldn't be done. */
    public function before(): self
    {
        return match ($this) {
            self::Writing => self::Waiting,
            self::Checking => self::Written,
            self::Drawing => self::Approved,
            self::Publishing => self::Drawn,
            default => $this,
        };
    }

    /**
     * The queues that may hold the job of a page that waits for a step or was interrupted in it. The first step has two:
     * Desk::nextJob() picks one.
     *
     * @return list<string>
     */
    public function queues(): array
    {
        return match ($this->before()) {
            self::Waiting => ['rewriting', 'writing'],
            self::Written => ['checking'],
            self::Approved => ['drawing'],
            self::Drawn => ['publishing'],
            default => [],
        };
    }

    public function needsWorker(): bool
    {
        return in_array($this, [self::Waiting, self::Written, self::Approved, self::Drawn], true);
    }

    public function isBeingWorkedOn(): bool
    {
        return in_array($this, [self::Writing, self::Checking, self::Drawing, self::Publishing], true);
    }
}
