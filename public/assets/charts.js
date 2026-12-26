/**
 * Interactive time and category charts for the statistics screens
 * (Administration → Channels, later the streamers' own tracking center).
 *
 * An element with data-chart holds the chart as JSON:
 *   { labels: [...], kind: 'date' | 'category', height: 260,
 *     tips: [...optional extra line per label...],
 *     views: [ { name, series: [ { name, values, type: 'bar'|'line',
 *       axis: 'left'|'right', color: 'ink'|'soft'|'ok'|'warn'|'danger'|'purple',
 *       format: 'int'|'dec'|'hours', stack: 'name', faint: true } ] } ] }
 * With link (an address with {label} in it), a click on the chart opens
 * that address for the label clicked, to go down to its detail.
 * With more than one view, buttons switch between them. The chart is an
 * inline SVG drawn to the element's width (again when it resizes), in the
 * theme's chart colours; hovering (or touching) shows every series' value
 * at that point, and a click on a legend entry hides or shows its series.
 *
 * No library: the pages' content security policy allows only StreamOrg's
 * own scripts.
 */
(function () {
    'use strict';

    const NS = 'http://www.w3.org/2000/svg';
    const COLORS = {
        ink: 'var(--chart-ink)', soft: 'var(--chart-ink-soft)', ok: 'var(--ok)', warn: 'var(--warn)',
        danger: 'var(--danger)', purple: 'var(--chart-3, #8b5cf6)', muted: 'var(--muted)'
    };
    const PAD = { top: 14, right: 14, bottom: 28, left: 44 };

    function lang() {
        return document.documentElement.lang || 'en';
    }

    function number(value, format) {
        const opts = format === 'int' ? { maximumFractionDigits: 0 } : { maximumFractionDigits: 1 };
        const text = new Intl.NumberFormat(lang(), opts).format(value || 0);
        return format === 'hours' ? text + ' h' : text;
    }

    function compact(value) {
        return new Intl.NumberFormat(lang(), { notation: 'compact', maximumFractionDigits: 1 }).format(value);
    }

    function dateLabel(iso, long) {
        const parts = String(iso).split('-').map(Number);
        if (parts.length !== 3) return String(iso);
        const date = new Date(parts[0], parts[1] - 1, parts[2]);
        const opts = long ? { weekday: 'short', day: '2-digit', month: 'short', year: 'numeric' } : { day: '2-digit', month: '2-digit' };
        return new Intl.DateTimeFormat(lang(), opts).format(date);
    }

    function node(name, attrs, parent) {
        const el = document.createElementNS(NS, name);
        Object.keys(attrs || {}).forEach(function (k) { el.setAttribute(k, attrs[k]); });
        if (parent) parent.appendChild(el);
        return el;
    }

    /**
     * Round axis steps: the top of the axis and its step for a maximum,
     * so gridlines fall on 1, 2, 2.5 or 5 times a power of ten.
     */
    function niceScale(max, ticks) {
        if (!(max > 0)) return { top: 1, step: 0.25 };
        const raw = max / ticks;
        const power = Math.pow(10, Math.floor(Math.log10(raw)));
        const step = [1, 2, 2.5, 5, 10].map(function (m) { return m * power; }).find(function (s) { return s >= raw; });
        return { top: Math.ceil(max / step) * step, step: step };
    }

    function render(box) {
        const spec = box._spec;
        const view = spec.views[box._view || 0];
        const hidden = box._hidden || {};
        const labels = spec.labels || [];
        const n = labels.length;
        const width = Math.max(260, box.querySelector('.chart-canvas').clientWidth);
        const height = spec.height || 260;
        const canvas = box.querySelector('.chart-canvas');
        const series = view.series.filter(function (s) { return !hidden[s.name]; });
        const hasRight = series.some(function (s) { return s.axis === 'right'; });
        const pad = { top: PAD.top, right: hasRight ? 44 : PAD.right, bottom: PAD.bottom, left: PAD.left };
        const plotW = width - pad.left - pad.right;
        const plotH = height - pad.top - pad.bottom;

        function axisMax(axis) {
            let max = 0;
            const stacks = {};
            series.filter(function (s) { return (s.axis || 'left') === axis; }).forEach(function (s) {
                s.values.forEach(function (v, i) {
                    if (s.stack) {
                        stacks[s.stack] = stacks[s.stack] || [];
                        stacks[s.stack][i] = (stacks[s.stack][i] || 0) + (v || 0);
                        max = Math.max(max, stacks[s.stack][i]);
                    } else {
                        max = Math.max(max, v || 0);
                    }
                });
            });
            return niceScale(max, 4);
        }

        const scales = { left: axisMax('left'), right: axisMax('right') };
        const slot = plotW / Math.max(1, n);
        const x = function (i) { return pad.left + slot * i + slot / 2; };
        const y = function (v, axis) { return pad.top + plotH - (v / scales[axis || 'left'].top) * plotH; };

        canvas.replaceChildren();
        const svg = node('svg', { viewBox: '0 0 ' + width + ' ' + height, width: width, height: height, role: 'img', class: 'chart-svg' }, canvas);
        if (spec.title) node('title', {}, svg).textContent = spec.title;

        for (let t = 0; t <= scales.left.top + 1e-9; t += scales.left.step) {
            const gy = y(t, 'left');
            node('line', { x1: pad.left, x2: width - pad.right, y1: gy, y2: gy, class: 'chart-grid-line' }, svg);
            node('text', { x: pad.left - 8, y: gy + 4, 'text-anchor': 'end', class: 'chart-axis' }, svg).textContent = compact(t);
        }

        if (hasRight) {
            for (let t = 0; t <= scales.right.top + 1e-9; t += scales.right.step) {
                node('text', { x: width - pad.right + 8, y: y(t, 'right') + 4, class: 'chart-axis' }, svg).textContent = compact(t);
            }
        }

        const every = Math.max(1, Math.ceil(n / Math.max(2, Math.floor(plotW / 62))));
        labels.forEach(function (label, i) {
            if (i % every !== 0 && i !== n - 1) return;
            if (i === n - 1 && i % every !== 0 && (n - 1) % every < every / 2) return;
            node('text', { x: x(i), y: height - 8, 'text-anchor': 'middle', class: 'chart-axis' }, svg).textContent =
                spec.kind === 'date' ? dateLabel(label, false) : String(label).slice(0, 10);
        });

        const bars = series.filter(function (s) { return s.type === 'bar'; });
        const groups = [];
        bars.forEach(function (s) {
            const key = s.stack || s.name;
            if (groups.indexOf(key) === -1) groups.push(key);
        });
        const groupW = Math.min(28, slot * 0.78 / Math.max(1, groups.length));
        const base = {};

        bars.forEach(function (s) {
            const g = groups.indexOf(s.stack || s.name);
            const offset = (g - (groups.length - 1) / 2) * groupW;
            s.values.forEach(function (v, i) {
                if (!v) return;
                const key = (s.stack || s.name) + ':' + i;
                const from = base[key] || 0;
                const top = y(from + v, s.axis);
                const bottom = y(from, s.axis);
                base[key] = from + v;
                node('rect', {
                    x: x(i) + offset - groupW / 2 + 0.5, y: top, width: Math.max(1, groupW - 1), height: Math.max(0.5, bottom - top),
                    rx: Math.min(3, groupW / 4), fill: COLORS[s.color] || COLORS.ink, class: 'chart-bar' + (s.faint ? ' faint' : '')
                }, svg);
            });
        });

        series.filter(function (s) { return s.type !== 'bar'; }).forEach(function (s) {
            const color = COLORS[s.color] || COLORS.ink;
            let d = '';
            let first = 0;
            let last = n - 1;
            s.values.forEach(function (v, i) {
                if (s.skip_empty && !v) return;
                if (d === '') first = i;
                last = i;
                d += (d ? 'L' : 'M') + x(i).toFixed(1) + ' ' + y(v || 0, s.axis).toFixed(1);
            });
            if (d === '') return;
            if (s.area) {
                node('path', { d: d + 'L' + x(last).toFixed(1) + ' ' + y(0) + 'L' + x(first).toFixed(1) + ' ' + y(0) + 'Z', fill: color, class: 'chart-area' }, svg);
            }
            node('path', { d: d, fill: 'none', stroke: color, 'stroke-width': 2, 'stroke-linejoin': 'round', 'stroke-linecap': 'round', class: 'chart-line' + (s.dashed ? ' dashed' : '') }, svg);
            if (n <= 45) {
                s.values.forEach(function (v, i) {
                    if (v) node('circle', { cx: x(i), cy: y(v, s.axis), r: 2.6, fill: color, class: 'chart-dot' }, svg);
                });
            }
        });

        const guide = node('line', { y1: pad.top, y2: pad.top + plotH, class: 'chart-guide', visibility: 'hidden' }, svg);
        const hit = node('rect', { x: pad.left, y: pad.top, width: plotW, height: plotH, fill: 'transparent', class: 'chart-hit' }, svg);
        const tip = box.querySelector('.chart-tip');

        function show(event) {
            const rect = svg.getBoundingClientRect();
            const px = (event.touches ? event.touches[0].clientX : event.clientX) - rect.left;
            const i = Math.max(0, Math.min(n - 1, Math.floor((px - pad.left) / slot)));
            guide.setAttribute('x1', x(i));
            guide.setAttribute('x2', x(i));
            guide.setAttribute('visibility', 'visible');
            tip.replaceChildren();
            const head = document.createElement('strong');
            head.textContent = spec.kind === 'date' ? dateLabel(labels[i], true) : String(labels[i]);
            tip.appendChild(head);
            if (spec.tips && spec.tips[i]) {
                const extra = document.createElement('small');
                extra.textContent = spec.tips[i];
                tip.appendChild(extra);
            }
            series.forEach(function (s) {
                const row = document.createElement('span');
                const dot = document.createElement('i');
                dot.style.background = COLORS[s.color] || COLORS.ink;
                const name = document.createElement('em');
                name.textContent = s.name;
                const value = document.createElement('b');
                value.textContent = s.skip_empty && !s.values[i] ? '—' : number(s.values[i], s.format);
                row.append(dot, name, value);
                tip.appendChild(row);
            });
            if (spec.link && spec.linkHint) {
                const more = document.createElement('small');
                more.className = 'chart-tip-more';
                more.textContent = spec.linkHint;
                tip.appendChild(more);
            }
            tip.hidden = false;
            const left = x(i) + 14;
            tip.style.left = (left + tip.offsetWidth > width ? x(i) - tip.offsetWidth - 14 : left) + 'px';
            tip.style.top = pad.top + 'px';
        }

        function hide() {
            guide.setAttribute('visibility', 'hidden');
            tip.hidden = true;
        }

        if (spec.link) {
            hit.classList.add('chart-link');
            hit.addEventListener('click', function (event) {
                const rect = svg.getBoundingClientRect();
                const i = Math.max(0, Math.min(n - 1, Math.floor((event.clientX - rect.left - pad.left) / slot)));
                const href = spec.link.replace('{label}', encodeURIComponent(labels[i]));
                if (window.Turbo) window.Turbo.visit(href); else window.location.href = href;
            });
        }

        hit.addEventListener('mousemove', show);
        hit.addEventListener('touchstart', show, { passive: true });
        hit.addEventListener('touchmove', show, { passive: true });
        hit.addEventListener('mouseleave', hide);
        hit.addEventListener('touchend', hide);

        const legend = box.querySelector('.chart-legend');
        legend.replaceChildren();
        view.series.forEach(function (s) {
            const item = document.createElement('button');
            item.type = 'button';
            item.className = 'chart-key' + (hidden[s.name] ? ' off' : '');
            item.setAttribute('aria-pressed', hidden[s.name] ? 'false' : 'true');
            const swatch = document.createElement('i');
            swatch.className = (s.type === 'bar' ? 'bar' : 'line') + (s.faint ? ' faint' : '');
            swatch.style.background = COLORS[s.color] || COLORS.ink;
            const total = s.values.reduce(function (a, v) { return a + (v || 0); }, 0);
            const text = document.createElement('span');
            text.textContent = s.name;
            item.append(swatch, text);
            if (s.total !== false) {
                const sum = document.createElement('small');
                sum.textContent = s.total === 'max'
                    ? number(Math.max.apply(null, s.values.concat([0])), s.format)
                    : s.total === 'avg' ? number(total / Math.max(1, s.values.filter(function (v) { return v; }).length), s.format) : number(total, s.format);
                item.appendChild(sum);
            }
            item.addEventListener('click', function () {
                box._hidden = Object.assign({}, box._hidden);
                box._hidden[s.name] = !box._hidden[s.name];
                render(box);
            });
            legend.appendChild(item);
        });
    }

    function setup(box) {
        if (box._spec) return;
        try {
            box._spec = JSON.parse(box.dataset.chart);
        } catch (e) {
            return;
        }
        box._view = 0;
        box.classList.add('chart-box');

        if (box._spec.views.length > 1) {
            const tabs = document.createElement('div');
            tabs.className = 'chart-views';
            tabs.setAttribute('role', 'tablist');
            box._spec.views.forEach(function (v, i) {
                const b = document.createElement('button');
                b.type = 'button';
                b.textContent = v.name;
                b.setAttribute('role', 'tab');
                b.setAttribute('aria-selected', i === 0 ? 'true' : 'false');
                b.addEventListener('click', function () {
                    box._view = i;
                    box._hidden = {};
                    tabs.querySelectorAll('button').forEach(function (o, j) { o.setAttribute('aria-selected', j === i ? 'true' : 'false'); });
                    render(box);
                });
                tabs.appendChild(b);
            });
            box.appendChild(tabs);
        }

        const canvas = document.createElement('div');
        canvas.className = 'chart-canvas';
        const tip = document.createElement('div');
        tip.className = 'chart-tip';
        tip.hidden = true;
        const legend = document.createElement('div');
        legend.className = 'chart-legend';
        box.append(canvas, tip, legend);
        render(box);

        if (window.ResizeObserver) {
            let last = canvas.clientWidth;
            box._observer = new ResizeObserver(function () {
                if (Math.abs(canvas.clientWidth - last) < 4) return;
                last = canvas.clientWidth;
                render(box);
            });
            box._observer.observe(canvas);
        }
    }

    /**
     * The channel switcher and period links keep the page's other choices:
     * picking a channel opens it for the same period.
     */
    function bindSwitcher() {
        document.querySelectorAll('select[data-channel-switch]').forEach(function (select) {
            if (select._bound) return;
            select._bound = true;
            select.addEventListener('change', function () {
                const url = select.value;
                if (!url) return;
                if (window.Turbo) window.Turbo.visit(url);
                else window.location.href = url;
            });
        });
    }

    function init() {
        document.querySelectorAll('[data-chart]').forEach(setup);
        bindSwitcher();
    }

    window.StreamOrgCharts = { draw: setup };

    document.addEventListener('turbo:load', init);
    document.addEventListener('turbo:before-cache', function () {
        document.querySelectorAll('[data-chart]').forEach(function (box) {
            if (box._observer) box._observer.disconnect();
            box._spec = null;
            box.replaceChildren();
        });
    });
    if (!window.Turbo) {
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
        else init();
    }
})();
