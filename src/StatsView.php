<?php
declare(strict_types=1);

/**
 * Pieces of the statistics screens (Administration → Channels and the
 * streamers' own tracking center): number tiles with their change against
 * the period before and a sparkline, inline bars, the weekday × hour heat
 * map and the interactive charts (public/assets/charts.js). Markup only;
 * the numbers come from ChannelStats.
 */
final class StatsView
{
    /** A number as the screens show it: 'int', 'dec' (one decimal), 'hours' (h) or 'pct' (%). */
    public static function num(int|float|null $value, string $format = 'int'): string
    {
        $value = (float) ($value ?? 0);

        return match ($format) {
            'dec'   => local_number($value, abs($value) >= 100 ? 0 : 1),
            'hours' => local_number($value, abs($value) >= 100 ? 0 : 1) . ' h',
            'pct'   => local_number($value, abs($value) >= 10 ? 0 : 1) . '%',
            default => local_number(round($value)),
        };
    }

    /** A length of time as "4h 38m" (or "38m"). */
    public static function duration(int $seconds): string
    {
        $minutes = intdiv(max(0, $seconds) + 30, 60);

        return $minutes >= 60 ? intdiv($minutes, 60) . 'h ' . str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT) . 'm' : $minutes . 'm';
    }

    /** A share in percent, or 0 without a whole. */
    public static function share(float $part, float $whole): float
    {
        return $whole > 0 ? $part / $whole * 100 : 0.0;
    }

    /**
     * The change against the period before as a small badge: up (good),
     * down (bad) or new; $lowerIsBetter flips the colours.
     */
    public static function delta(float $now, ?float $before, bool $lowerIsBetter = false): string
    {
        if ($before === null) {
            return '';
        }

        $change = ChannelStats::change($now, $before);

        if ($change === null) {
            return $now > 0 ? '<span class="delta new" title="' . e(__('ui.channel_stats.delta_new_hint')) . '">' . e(__('ui.channel_stats.delta_new')) . '</span>' : '';
        }

        if (abs($change) < 0.5) {
            return '<span class="delta flat" title="' . e(__('ui.channel_stats.delta_hint')) . '">=</span>';
        }

        $good = ($change > 0) !== $lowerIsBetter;

        return sprintf(
            '<span class="delta %s" title="%s">%s %s%%</span>',
            $good ? 'up' : 'down',
            e(sprintf(__('ui.channel_stats.delta_before'), self::num($before, $before != floor($before) ? 'dec' : 'int'))),
            $change > 0 ? '▲' : '▼',
            e(local_number(abs($change), abs($change) >= 10 ? 0 : 1)),
        );
    }

    /**
     * A number tile: label, value, change against the period before and a
     * sparkline of the period's days.
     *
     * @param list<int|float> $spark
     */
    public static function kpi(string $label, int|float $value, ?float $before, string $format = 'int', array $spark = [], string $hint = '', string $sub = ''): string
    {
        return '<div class="kpi"' . ($hint !== '' ? ' title="' . e($hint) . '"' : '') . '>'
            . '<span class="kpi-label">' . e($label) . '</span>'
            . '<span class="kpi-value">' . e(self::num($value, $format)) . self::delta((float) $value, $before) . '</span>'
            . ($sub !== '' ? '<span class="kpi-sub">' . e($sub) . '</span>' : '')
            . ($spark !== [] && max($spark) > 0 ? self::spark($spark) : '')
            . '</div>';
    }

    /**
     * A sparkline: the values as a small area, scaled to their own
     * maximum, in the theme's chart colour.
     *
     * @param list<int|float> $values
     */
    public static function spark(array $values, string $class = 'spark'): string
    {
        $values = array_values($values);
        $n      = count($values);
        $max    = $n > 0 ? max(max($values), 0.0001) : 1;

        if ($n < 2) {
            return '';
        }

        $points = [];

        foreach ($values as $i => $v) {
            $points[] = round($i / ($n - 1) * 100, 2) . ',' . round(26 - ((float) $v / $max) * 24, 2);
        }

        $line = implode(' ', $points);

        return '<svg class="' . e($class) . '" viewBox="0 0 100 28" preserveAspectRatio="none" aria-hidden="true">'
            . '<polygon points="0,28 ' . $line . ' 100,28" class="spark-area"/>'
            . '<polyline points="' . $line . '" class="spark-line" vector-effect="non-scaling-stroke"/></svg>';
    }

    /**
     * A total per stream, with its change against the period before, for
     * the line under a total's tile: fewer streams lower every total, but
     * not what each stream brought. Empty when there was no stream.
     */
    public static function perStream(float $total, int $streams, ?float $beforeTotal, ?float $beforeStreams, string $format = 'dec'): string
    {
        if ($streams === 0) {
            return '';
        }

        $now  = $total / $streams;
        $text = sprintf(__('ui.channel_stats.per_stream'), self::num($now, $format));

        if ($beforeTotal !== null && $beforeStreams !== null && $beforeStreams > 0) {
            $change = ChannelStats::change($now, $beforeTotal / $beforeStreams);

            if ($change !== null) {
                $text .= ' (' . ($change >= 0 ? '▲' : '▼') . ' ' . self::num(abs($change), 'pct') . ')';
            }
        }

        return $text;
    }

    /**
     * Only the days that had a stream, for averages drawn as a line: a day
     * without a stream has no viewers to average, and drawing it as 0
     * would look like a drop.
     *
     * @param list<int|float> $values
     * @return list<int|float>
     */
    public static function streamDays(array $values): array
    {
        return array_values(array_filter($values, static fn ($v): bool => $v > 0));
    }

    /** A bar inside a table cell or list: its length against $max, with the text beside it. */
    public static function bar(float $value, float $max, string $text, string $tone = ''): string
    {
        $width = $max > 0 ? max(1.5, min(100, $value / $max * 100)) : 0;

        return '<span class="hbar' . ($tone !== '' ? ' ' . e($tone) : '') . '"><span class="hbar-fill" style="width:' . round($width, 1) . '%"></span>'
            . '<span class="hbar-text">' . e($text) . '</span></span>';
    }

    /**
     * Parts of a whole as one split bar with a legend (counts and shares).
     *
     * @param list<array{label:string, value:int|float, tone:string}> $parts
     */
    public static function split(array $parts): string
    {
        $total = array_sum(array_column($parts, 'value'));

        if ($total <= 0) {
            return '<p class="empty small">' . e(__('ui.channel_stats.no_data')) . '</p>';
        }

        $bar    = '<div class="split">';
        $legend = '<ul class="split-legend">';

        foreach ($parts as $p) {
            $pct = $p['value'] / $total * 100;

            if ($pct > 0) {
                $bar .= '<span class="split-part ' . e($p['tone']) . '" style="flex-grow:' . round($pct, 2) . '" title="' . e($p['label'] . ': ' . self::num($p['value']) . ' (' . self::num($pct, 'pct') . ')') . '"></span>';
            }

            $legend .= '<li><i class="' . e($p['tone']) . '"></i>' . e($p['label']) . ' <b>' . e(self::num($p['value'])) . '</b> <small class="muted">' . e(self::num($pct, 'pct')) . '</small></li>';
        }

        return $bar . '</div>' . $legend . '</ul>';
    }

    /**
     * When the channel is live, weekday × hour: each cell's shade is the
     * time live in that hour of the week, its tooltip the average viewers
     * ($cell: the tooltip's text, with the hours and the viewers; $format:
     * how the first number is shown, for maps of counts rather than hours; $none: an empty
     * cell's text).
     *
     * @param array{hours:array<int, array<int, float>>, viewers:array<int, array<int, float>>, max:float} $heat
     */
    public static function heatmap(array $heat, string $cell = 'ui.channel_stats.heat_cell', string $empty = 'ui.channel_stats.no_lives', string $format = 'hours', string $none = 'ui.channel_stats.heat_empty'): string
    {
        if ($heat['max'] <= 0) {
            return '<p class="empty small">' . e(__($empty)) . '</p>';
        }

        $order = [1, 2, 3, 4, 5, 6, 0];
        $html  = '<div class="heat" role="img" aria-label="' . e(__('ui.channel_stats.heat_title')) . '"><span></span>';

        for ($h = 0; $h < 24; $h++) {
            $html .= '<span class="heat-hour">' . ($h % 3 === 0 ? $h : '') . '</span>';
        }

        foreach ($order as $day) {
            $html .= '<span class="heat-day">' . e(__('ui.weekday_short.' . ($day === 0 ? 7 : $day))) . '</span>';

            for ($h = 0; $h < 24; $h++) {
                $hours = $heat['hours'][$day][$h];
                $level = $hours > 0 ? max(0.12, $hours / $heat['max']) : 0;
                $title = __('ui.weekday_short.' . ($day === 0 ? 7 : $day)) . ' ' . sprintf('%02d:00', $h) . ' — '
                    . ($hours > 0 ? sprintf(__($cell), self::num($hours, $format), self::num($heat['viewers'][$day][$h], 'dec')) : __($none));
                $html .= '<span class="heat-cell" style="--level:' . round($level, 3) . '" title="' . e($title) . '"></span>';
            }
        }

        return $html . '</div>';
    }

    /**
     * What someone gave, in short ("2 subs · 5 gifted · 300 bits"), or a
     * dash.
     *
     * @param array{subs:int, gifted:int, bits:int} $v
     */
    public static function support(array $v): string
    {
        $parts = [];

        foreach (['subs' => 'support_subs', 'gifted' => 'support_gifted', 'bits' => 'support_bits'] as $key => $label) {
            if (($v[$key] ?? 0) > 0) {
                $parts[] = sprintf(__('ui.audience.' . $label), self::num($v[$key]));
            }
        }

        return $parts === [] ? '—' : implode(' · ', $parts);
    }

    /**
     * Twitch's level in a table cell (TwitchLevel): the average viewers of
     * a stream, with the median, the streams live at once and, when the
     * numbers are from another time, when they were collected.
     *
     * @param ?array{average:float, median:float, streams:float, far:?string} $level
     */
    public static function twitch(?array $level): string
    {
        if ($level === null) {
            return '—';
        }

        return e(self::num($level['average'], 'dec')) . ' <small class="muted block nowrap">'
            . e(sprintf(__('ui.twitch_level.cell'), self::num($level['median'], 'dec'))) . '</small><small class="muted block nowrap">'
            . e(sprintf(__('ui.twitch_level.live'), self::num($level['streams'], $level['streams'] < 10 && $level['streams'] != floor($level['streams']) ? 'dec' : 'int'))) . '</small>'
            . ($level['far'] !== null ? '<small class="muted block">' . e(sprintf(__('ui.twitch_level.far'), fmt_datetime($level['far'], 'd/m H:i'))) . '</small>' : '');
    }

    /**
     * What the Twitch numbers of a period are made of.
     *
     * @param array{hours:int, from:string, to:string} $collected TwitchLevel::collected()
     */
    public static function twitchNote(array $collected): string
    {
        return __('ui.twitch_level.explain') . ' ' . ($collected['hours'] === 1
            ? sprintf(__('ui.twitch_level.one_hour'), fmt_datetime($collected['from'], 'd/m/Y H:i'))
            : sprintf(__('ui.twitch_level.hours'), self::num($collected['hours']), fmt_datetime($collected['from'], 'd/m/Y H:i'), fmt_datetime($collected['to'], 'd/m/Y H:i')));
    }

    /**
     * An interactive chart (see public/assets/charts.js).
     *
     * @param array<string, mixed> $spec
     */
    public static function chart(array $spec): string
    {
        return '<div class="stats-chart" data-chart="' . e(json_encode($spec, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION)) . '"></div>';
    }

    /**
     * A series for chart(): name, values and how they are drawn.
     *
     * @param list<int|float> $values
     * @param array<string, mixed> $options type, axis, color, format, stack, total, area
     * @return array<string, mixed>
     */
    public static function series(string $name, array $values, array $options = []): array
    {
        return ['name' => $name, 'values' => array_values($values)] + $options + ['type' => 'line', 'axis' => 'left', 'color' => 'ink', 'format' => 'int'];
    }
}
