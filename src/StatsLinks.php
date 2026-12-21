<?php
declare(strict_types=1);

/**
 * Where the statistics screens link to: Administration's pages (any
 * channel, viewers across channels), or a channel's own statistics area
 * (/stats), where every link stays in that one channel. For a moderator the
 * channel they are looking at rides along in the address; it is checked
 * against their access on every request (StatsController), never trusted.
 */
final class StatsLinks
{
    private function __construct(private readonly bool $admin, private readonly ?int $channel)
    {
    }

    public static function admin(): self
    {
        return new self(true, null);
    }

    /** A channel's own area; $channel when it is not the signed-in streamer's own. */
    public static function channel(?int $channel): self
    {
        return new self(false, $channel);
    }

    public function isAdmin(): bool
    {
        return $this->admin;
    }

    /** A moderator looking at a channel that let them in (not their own). */
    public function isModerator(): bool
    {
        return !$this->admin && $this->channel !== null;
    }

    /** @param array<string, mixed> $query */
    public function overview(int $id, int $days, array $query = []): string
    {
        return $this->admin ? self::build('/admin/channels/view', ['id' => $id, 'days' => $days] + $query) : $this->own('/stats', ['days' => $days] + $query);
    }

    /** @param array<string, mixed> $query */
    public function audience(int $id, int $days, array $query = []): string
    {
        return $this->admin ? self::build('/admin/channels/audience', ['id' => $id, 'days' => $days] + $query) : $this->own('/stats/audience', ['days' => $days] + $query);
    }

    /** One live in detail. */
    public function stream(int $liveId): string
    {
        return $this->admin ? self::build('/admin/channels/stream', ['id' => $liveId]) : $this->own('/stats/stream', ['id' => $liveId]);
    }

    public function viewer(string $viewerId, int $days): string
    {
        return $this->admin ? self::build('/admin/viewers/view', ['id' => $viewerId, 'days' => $days]) : $this->own('/stats/viewer', ['id' => $viewerId, 'days' => $days]);
    }

    /** @param array<string, mixed> $query */
    public function categories(int $days, array $query = []): string
    {
        return $this->admin ? self::build('/admin/categories', ['days' => $days] + $query) : $this->own('/stats/categories', ['days' => $days] + $query);
    }

    /** @param array<string, mixed> $query */
    public function category(string $categoryId, int $days, array $query = []): string
    {
        return $this->admin ? self::build('/admin/categories/view', ['id' => $categoryId, 'days' => $days] + $query) : $this->own('/stats/category', ['id' => $categoryId, 'days' => $days] + $query);
    }

    /** @param array<string, mixed> $query */
    private function own(string $path, array $query): string
    {
        unset($query['channel']);

        return self::build($path, $query + ['channel' => $this->channel]);
    }

    /** @param array<string, mixed> $query */
    private static function build(string $path, array $query): string
    {
        $query = array_filter($query, static fn ($v, string $k): bool => $v !== null && $v !== '' && !($k === 'show' && $v === 'all') && !($k === 'page' && (int) $v === 1), ARRAY_FILTER_USE_BOTH);

        return url($path . ($query === [] ? '' : '?' . http_build_query($query)));
    }
}
