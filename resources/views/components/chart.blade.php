@props([
    'title',
    'labels' => [],
    'values' => [],
    'color' => '#7c3aed',
    'prefix' => '',
    'suffix' => '',
    'type' => 'mixed',
])
@php
    $chartId = 'chart-' . \Illuminate\Support\Str::random(10);
    $labels = array_values($labels);
    $values = array_map(fn ($v) => round((float) $v, 2), array_values($values));
    $total = array_sum($values);
    $hasData = count($labels) > 0;
    $fullLabels = $labels;
    $shortLabels = array_map(function ($label) {
        $label = trim((string) $label);
        if (mb_strlen($label) <= 4) {
            return $label;
        }
        $parts = preg_split('/[\s\/\-&]+/u', $label, -1, PREG_SPLIT_NO_EMPTY);
        $initials = '';
        foreach ($parts as $part) {
            $part = preg_replace('/[^\pL\pN]/u', '', $part);
            if ($part === '') {
                continue;
            }
            $initials .= mb_strtoupper(mb_substr($part, 0, 1));
        }
        $initials = $initials !== '' ? mb_substr($initials, 0, 5) : mb_substr($label, 0, 4);
        return $initials;
    }, $labels);
@endphp
<div class="chart-card">
    <div class="chart-card-head">
        <span>{{ $title }}</span>
        @if ($hasData)
            <span class="chart-total">{{ $prefix }}{{ number_format($total, 2) }}{{ $suffix }}</span>
        @endif
    </div>
    @if ($hasData)
        <div class="chart-canvas-wrap">
            <canvas id="{{ $chartId }}"></canvas>
        </div>
        <script>
            (function () {
                const render = function () {
                    const el = document.getElementById(@json($chartId));
                    if (!el || !window.Chart) return;
                    const labels = @json($shortLabels);
                    const fullLabels = @json($fullLabels);
                    const values = @json($values);
                    const color = @json($color);
                    const prefix = @json($prefix);
                    const suffix = @json($suffix);
                    const ctx = el.getContext('2d');
                    const gradient = ctx.createLinearGradient(0, 0, 0, 220);
                    gradient.addColorStop(0, color + '33');
                    gradient.addColorStop(1, color + '00');
                    new Chart(ctx, {
                        data: {
                            labels: labels,
                            datasets: [
                                {
                                    type: 'bar',
                                    label: @json($title),
                                    data: values,
                                    backgroundColor: color + '99',
                                    hoverBackgroundColor: color,
                                    borderColor: color,
                                    borderWidth: 1,
                                    borderRadius: 4,
                                    barPercentage: 0.55,
                                    categoryPercentage: 0.75,
                                    maxBarThickness: 14,
                                    order: 2
                                },
                                {
                                    type: 'line',
                                    label: @json($title) + ' Trend',
                                    data: values,
                                    borderColor: color,
                                    backgroundColor: gradient,
                                    fill: true,
                                    tension: 0.35,
                                    pointRadius: 2,
                                    pointHoverRadius: 5,
                                    pointBackgroundColor: color,
                                    borderWidth: 2,
                                    order: 1
                                }
                            ]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            interaction: { mode: 'index', intersect: false },
                            plugins: {
                                legend: { display: false },
                                tooltip: {
                                    backgroundColor: '#111827',
                                    padding: 10,
                                    callbacks: {
                                        title: function (items) {
                                            const i = items[0];
                                            return fullLabels[i.dataIndex] || i.label;
                                        },
                                        label: function (ctx) {
                                            const v = Number(ctx.parsed.y || 0).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
                                            return ctx.dataset.label + ': ' + prefix + v + suffix;
                                        }
                                    }
                                }
                            },
                            scales: {
                                x: {
                                    grid: { display: false },
                                    ticks: {
                                        maxRotation: 45,
                                        minRotation: 0,
                                        autoSkip: true,
                                        maxTicksLimit: 10,
                                        font: { size: 10 },
                                        color: '#6b7280'
                                    }
                                },
                                y: {
                                    beginAtZero: true,
                                    grid: { color: '#eef2f7' },
                                    ticks: {
                                        font: { size: 10 },
                                        color: '#6b7280',
                                        callback: function (v) { return Number(v).toLocaleString(); }
                                    }
                                }
                            }
                        }
                    });
                };
                if (window.Chart) { render(); }
                else { document.addEventListener('chartjs:ready', render, { once: true }); }
            })();
        </script>
    @else
        <div class="chart-empty">No data yet</div>
    @endif
</div>
