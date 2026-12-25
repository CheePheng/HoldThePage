<?php

namespace App\Ai;

use Illuminate\Contracts\Cache\Repository;

/**
 * When the AI is down, asking it again from every worker only makes things worse. After a few failures in a row all workers
 * pause together, then one of them tries, and the rest go on once it gets an answer.
 *
 * Texts and pictures come from different models, so each has a breaker of its own: one can be down while the other works.
 */
final readonly class AiBreaker
{
    private const string FAILURES = 'ai:failures:';

    private const string PAUSED_UNTIL = 'ai:paused-until:';

    private const string TRIAL = 'ai:trial:';

    private const int REMEMBER = 600;

    public function __construct(
        private Repository $cache,
        private int $limit,
        private int $pause,
        private int $longestPause = 60,
        private string $of = 'texts',
    ) {}

    /** @param string $what "texts" or "pictures" */
    public function of(string $what): self
    {
        return new self($this->cache, $this->limit, $this->pause, $this->longestPause, $what);
    }

    /** Seconds to wait before asking the AI, 0 when this worker may ask now. */
    public function wait(): int
    {
        $until = $this->pausedUntil();
        if ($until === null) {
            return 0;
        }
        $left = $until - now()->getTimestamp();
        if ($left > 0) {
            return $left;
        }

        return $this->cache->add(self::TRIAL.$this->of, 1, 60) ? 0 : 2;
    }

    /** The one that was let through had no question after all: the next one may go. */
    public function notAsked(): void
    {
        $this->cache->forget(self::TRIAL.$this->of);
    }

    public function answered(): void
    {
        if ($this->cache->get(self::FAILURES.$this->of) !== null || $this->pausedUntil() !== null) {
            $this->cache->forget(self::FAILURES.$this->of);
            $this->cache->forget(self::PAUSED_UNTIL.$this->of);
            $this->cache->forget(self::TRIAL.$this->of);
        }
    }

    public function failed(?int $retryAfter = null): void
    {
        $this->cache->add(self::FAILURES.$this->of, 0, self::REMEMBER);
        $failures = (int) $this->cache->increment(self::FAILURES.$this->of);
        // Counting up doesn't keep it longer, and an outage may last for hours.
        $this->cache->put(self::FAILURES.$this->of, $failures, self::REMEMBER);
        if ($failures >= $this->limit) {
            $pause = max($retryAfter ?? 0, min($this->longestPause, $this->pause * 2 ** min(5, $failures - $this->limit)));
            $this->cache->put(self::PAUSED_UNTIL.$this->of, now()->getTimestamp() + $pause, self::REMEMBER);
            $this->cache->forget(self::TRIAL.$this->of);
        }
    }

    public function pausedUntil(): ?int
    {
        $until = $this->cache->get(self::PAUSED_UNTIL.$this->of);

        return $until === null ? null : (int) $until;
    }
}
