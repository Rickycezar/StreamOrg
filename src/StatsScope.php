<?php
declare(strict_types=1);

/**
 * Whose statistics a query may read. A channel scope (a streamer looking
 * at their own channel) pins every query to that one channel: the channel
 * a caller asks for is ignored, and anything that needs other channels'
 * data (lists across channels, a viewer in other chats, comparisons with
 * other channels) refuses to run. Only the administrators' scope reads
 * across channels, and GlobalStats, which gives streamers only grouped
 * numbers. The statistics classes take a scope on every method
 * that could reach another channel's rows, so forgetting a filter fails
 * loudly instead of showing someone else's data.
 */
final class StatsScope
{
    private function __construct(private readonly ?int $channel)
    {
    }

    /** Administration: every channel. */
    public static function admin(): self
    {
        return new self(null);
    }

    /** One streamer's own channel and nothing else. */
    public static function channel(int $userId): self
    {
        if ($userId <= 0) {
            throw new InvalidArgumentException('A channel scope needs a channel.');
        }

        return new self($userId);
    }

    public function isAdmin(): bool
    {
        return $this->channel === null;
    }

    /**
     * The channel a query must be limited to: always the scope's own
     * channel; for administrators the one asked for, or null for all.
     */
    public function filter(?int $requested = null): ?int
    {
        return $this->channel ?? $requested;
    }

    /** The scope's channel; for administrators the one asked for, which must be given. */
    public function only(?int $requested = null): int
    {
        $channel = $this->filter($requested);

        if ($channel === null) {
            throw new LogicException('This statistic needs one channel.');
        }

        return $channel;
    }

    /** Stops anything that reads across channels outside Administration. */
    public function requireAdmin(): void
    {
        if (!$this->isAdmin()) {
            throw new LogicException('This statistic reads other channels and is for administrators only.');
        }
    }
}
