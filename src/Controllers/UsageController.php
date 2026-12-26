<?php
declare(strict_types=1);

/**
 * Administration → Usage: how StreamOrg is used, by section (overview,
 * planning, chat bot, vault, giveaways, game, access, security), over a
 * period, with
 * or without administrators' accounts (remembered for the session), and
 * one day or week in detail (a click on a chart). See UsageStats.
 */
final class UsageController
{
    /** The sections, in tab order, with their address. */
    public const TABS = [
        'overview'  => '/admin/usage',
        'planning'  => '/admin/usage/planning',
        'bot'       => '/admin/usage/bot',
        'vault'     => '/admin/usage/vault',
        'giveaways' => '/admin/usage/giveaways',
        'game'      => '/admin/usage/game',
        'access'    => '/admin/usage/access',
        'security'  => '/admin/usage/security',
    ];

    /** Session key of the "include administrators" choice. */
    private const ADMINS = 'usage_admins';

    /** GET /admin/usage */
    public static function overview(): void
    {
        self::show('overview');
    }

    /** GET /admin/usage/planning */
    public static function planning(): void
    {
        self::show('planning');
    }

    /** GET /admin/usage/bot */
    public static function bot(): void
    {
        self::show('bot');
    }

    /** GET /admin/usage/vault */
    public static function vault(): void
    {
        self::show('vault');
    }

    /** GET /admin/usage/giveaways */
    public static function giveaways(): void
    {
        self::show('giveaways');
    }

    /** GET /admin/usage/game */
    public static function game(): void
    {
        self::show('game');
    }

    /** GET /admin/usage/access */
    public static function access(): void
    {
        self::show('access');
    }

    /** GET /admin/usage/security */
    public static function security(): void
    {
        self::show('security');
    }

    /** GET /admin/usage/day?date=Y-m-d&span=1|7&from=<tab> — who did what in that day (or week). */
    public static function day(): void
    {
        Auth::requireAdmin();

        $date = (string) ($_GET['date'] ?? '');
        $span = (int) ($_GET['span'] ?? 1) === 7 ? 7 : 1;
        $from = array_key_exists((string) ($_GET['from'] ?? ''), self::TABS) ? (string) $_GET['from'] : 'overview';

        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        if ($day === false || $day->format('Y-m-d') !== $date || $day > new DateTimeImmutable('today')) {
            error_page(404);
        }

        $stats = new UsageStats(self::days(), self::admins());

        View::render('admin/usage/day', [
            'date'    => $date,
            'span'    => $span,
            'from'    => $from,
            'days'    => $stats->days,
            'admins'  => $stats->admins,
            'rows'     => $from === 'security' ? [] : $stats->day($date, $span),
            'viewers'  => $from === 'security' ? [] : $stats->dayViewers($date, $span),
            'security' => $from === 'security' ? $stats->securityDay($date, $span) : null,
        ], __('ui.usage.title'));
    }

    /** The period asked for, or 30 days. */
    public static function days(): int
    {
        $days = (int) ($_GET['days'] ?? 30);

        return in_array($days, UsageStats::PERIODS, true) ? $days : 30;
    }

    /** Whether administrators' accounts count: ?admins=1|0 changes it for the session; left out by default. */
    public static function admins(): bool
    {
        if (isset($_GET['admins'])) {
            $_SESSION[self::ADMINS] = $_GET['admins'] === '1';
        }

        return !empty($_SESSION[self::ADMINS]);
    }

    private static function show(string $tab): void
    {
        Auth::requireAdmin();

        $stats = new UsageStats(self::days(), self::admins());

        View::render('admin/usage/' . $tab, [
            'tab'   => $tab,
            'stats' => $stats,
            'report' => $stats->$tab(),
        ], __('ui.usage.title') . ' · ' . __('ui.usage.tab_' . $tab));
    }
}
