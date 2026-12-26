<?php
declare(strict_types=1);

/**
 * Pieces of the Administration → Usage screens on top of StatsView: number
 * tiles that open their detail, charts whose days open the day's detail,
 * people linked to their account, and splits labelled from the language
 * files. Markup only; the numbers come from UsageStats.
 */
final class UsageView
{
    /** A text of the usage screens. */
    public static function t(string $key): string
    {
        return __('ui.usage.' . $key);
    }

    /** An address of the usage screens, keeping the period. */
    public static function url(string $path, UsageStats $stats, array $extra = []): string
    {
        return url($path . '?' . http_build_query(['days' => $stats->days] + $extra));
    }

    /**
     * A number tile for a count and the count before it, opening $href when
     * given. $compare false leaves the change out (when the period before
     * is older than the data).
     *
     * @param array{0:float, 1:?float} $pair
     * @param list<int|float> $spark
     */
    public static function kpi(string $key, array $pair, array $spark = [], string $sub = '', ?string $href = null, bool $compare = true, string $format = 'int'): string
    {
        $hint = self::label('kpi', $key . '_hint');
        $tile = StatsView::kpi(self::t('kpi_' . $key), $pair[0], $compare && $pair[1] !== null ? $pair[1] : null, $format, $spark, $hint === $key . '_hint' ? '' : $hint, $sub);

        return $href === null ? $tile : '<a class="kpi-link" href="' . e($href) . '">' . $tile . '</a>';
    }

    /**
     * An interactive chart over the period's days (or weeks); a click on a
     * day opens what happened in it.
     *
     * @param list<array{name:string, series:list<array>}> $views
     */
    public static function chart(UsageStats $stats, string $tab, array $views, int $height = 260): string
    {
        return StatsView::chart([
            'kind'     => 'date',
            'labels'   => $stats->labels(),
            'height'   => $height,
            'views'    => $views,
            'link'     => url('/admin/usage/day') . '?date={label}&span=' . $stats->span() . '&from=' . $tab . '&days=' . $stats->days,
            'linkHint' => self::t($stats->span() === 7 ? 'click_week' : 'click_day'),
        ]);
    }

    /** A person's name opening their account, marked when an administrator. */
    public static function person(array $row): string
    {
        return '<a href="' . e(url('/admin/users/view?id=' . (int) $row['id'])) . '"><strong>' . e((string) $row['name']) . '</strong></a>'
            . (($row['role'] ?? '') === 'admin' ? ' <span class="badge">' . e(__('ui.admin_overview.admin')) . '</span>' : '');
    }

    /**
     * A split of counts by key, labelled "ui.usage.<prefix>_<key>", with a
     * tone per key (ink by default).
     *
     * @param array<string, int|float> $counts
     * @param array<string, string> $tones
     */
    public static function split(array $counts, string $prefix, array $tones = []): string
    {
        $parts = [];
        $cycle = ['ink', 'purple', 'ok', 'warn', 'soft', 'danger', 'muted'];
        $i     = 0;

        foreach ($counts as $key => $value) {
            $parts[] = ['label' => self::label($prefix, (string) $key), 'value' => $value, 'tone' => $tones[$key] ?? $cycle[$i++ % count($cycle)]];
        }

        return StatsView::split($parts);
    }

    /** The label of a key, or the key itself when there is none. */
    public static function label(string $prefix, string $key): string
    {
        $full = 'ui.usage.' . $prefix . '_' . $key;
        $text = __($full);

        return $text === $full ? $key : $text;
    }

    /** "12 of 40" style share line: the part, the whole and the percentage. */
    public static function share(float $part, float $whole): string
    {
        return sprintf(self::t('share'), StatsView::num($part), StatsView::num($whole), StatsView::num(StatsView::share($part, $whole), 'pct'));
    }

    /** A country with its flag, for lists. */
    public static function place(string $code): string
    {
        return '<span class="geo-place"><span class="geo-flag" aria-hidden="true">' . GeoIp::flag($code) . '</span>' . e(GeoIp::name($code)) . '</span>';
    }

    /** What an address is: a red mark with what it probed for a scanner, else its kind and robot. */
    public static function visitor(array $row): string
    {
        $class = (string) $row['class'];
        $agent = (string) $row['agent'];

        if ($class === 'scanner') {
            return '<span class="badge sec-scanner">⚑ ' . e(self::t('class_scanner')) . '</span> <small>' . e(self::probe($agent)) . '</small>';
        }

        return '<span class="badge sec-' . e($class) . '">' . e(self::t('class_' . $class)) . '</span> <small class="muted">' . e($agent) . '</small>';
    }

    /** The name of what a probe was after (SecurityLog::PROBES). */
    public static function probe(string $target): string
    {
        $label = self::label('probe', $target);

        return $label === $target ? self::t('probe_other') : $label;
    }

    /** An address with its country and network underneath. */
    public static function address(?string $ip, string $country, string $asn): string
    {
        return '<code class="geo-ip">' . e((string) ($ip ?? '—')) . '</code>'
            . '<small class="muted block">' . GeoIp::flag($country) . ' ' . e(GeoIp::name($country)) . ($asn !== '' ? ' · ' . e($asn) : '') . '</small>';
    }

    /**
     * A name typed in a failed sign-in, marked and linked when it is a real
     * account's (see UsageStats::withAccounts); "unknown name" when it was
     * not kept.
     */
    public static function typed(array $event): string
    {
        $typed = (string) ($event['typed'] ?? '');

        if ($typed === '') {
            return '<span class="muted">' . (in_array($event['scope'] ?? '', ['login', 'viewer'], true) ? e(self::t('unknown_name')) : '—') . '</span>';
        }

        $account = $event['account'] ?? null;
        $name    = e(mb_strimwidth($typed, 0, 40, '…'));

        if ($account === null) {
            return $name;
        }

        $href = $account['type'] === 'user' ? '/admin/users/view?id=' . $account['id'] : '/admin/viewers/view?id=' . rawurlencode((string) $account['twitch']);

        return $name . ' <a class="badge danger" href="' . e(url($href)) . '" title="' . e((string) $account['name']) . '">' . e(self::t('real_' . $account['type'])) . '</a>';
    }

    /** A date as the screens show it, or a dash. */
    public static function when(?string $at): string
    {
        return $at === null || $at === '' ? '—' : fmt_date($at);
    }
}
