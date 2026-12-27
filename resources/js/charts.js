import {
    ArcElement,
    BarController,
    BarElement,
    CategoryScale,
    Chart,
    DoughnutController,
    Legend,
    LinearScale,
    Tooltip,
} from 'chart.js';

Chart.register(
    ArcElement,
    BarController,
    BarElement,
    CategoryScale,
    LinearScale,
    DoughnutController,
    Legend,
    Tooltip,
);

const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const animationConfig = reducedMotion ? false : { duration: 220, easing: 'easeOutCubic' };

const FONT_FAMILY = "'Source Sans 3', 'Segoe UI', sans-serif";
const COLOR_NAVY = '#1e3a5f';
const COLOR_BLUE = '#2c5282';
const COLOR_SLATE = '#475569';
const COLOR_PENDING = '#cbd5e1';
const COLOR_GRID = '#d5dfe9';
const COLOR_TEXT = '#2d3748';
const COLOR_RED = '#991b1b';
const COLOR_RANGE_FILL = '#dbeafe';

function mountChart(host, build) {
    const raw = host.dataset.chartPayload;
    const canvas = host.querySelector('canvas');
    if (!raw || !canvas) return;
    host.classList.add('ct-chart-enhanced');
    try {
        build(canvas, JSON.parse(raw));
    } catch {
        host.classList.remove('ct-chart-enhanced');
    }
}

function initFlowChart(host) {
    mountChart(host, (canvas, payload) => {
        new Chart(canvas, {
            type: 'bar',
            data: {
                labels: payload.labels,
                datasets: [
                    {
                        data: payload.values,
                        backgroundColor: [COLOR_BLUE, COLOR_NAVY],
                        borderRadius: 4,
                        barThickness: 28,
                    },
                ],
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                animation: animationConfig,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: COLOR_NAVY,
                        titleFont: { family: FONT_FAMILY, weight: '600' },
                        bodyFont: { family: FONT_FAMILY },
                        padding: 10,
                    },
                },
                scales: {
                    x: {
                        beginAtZero: true,
                        suggestedMax: payload.suggestedMax || 4,
                        ticks: {
                            precision: 0,
                            color: COLOR_SLATE,
                            font: { family: FONT_FAMILY, size: 12 },
                        },
                        grid: { color: COLOR_GRID },
                        border: { display: false },
                    },
                    y: {
                        ticks: {
                            color: COLOR_TEXT,
                            font: { family: FONT_FAMILY, size: 13, weight: '600' },
                        },
                        grid: { display: false },
                        border: { display: false },
                    },
                },
            },
        });
    });
}

function initOutcomeChart(host) {
    mountChart(host, (canvas, payload) => {
        new Chart(canvas, {
            type: 'doughnut',
            data: {
                labels: payload.labels,
                datasets: [
                    {
                        data: payload.values,
                        backgroundColor: [COLOR_NAVY, COLOR_PENDING],
                        borderColor: '#ffffff',
                        borderWidth: 2,
                        hoverOffset: 4,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '58%',
                animation: animationConfig,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: COLOR_NAVY,
                        titleFont: { family: FONT_FAMILY, weight: '600' },
                        bodyFont: { family: FONT_FAMILY },
                        padding: 10,
                        callbacks: {
                            label(ctx) {
                                const total = ctx.dataset.data.reduce((sum, n) => sum + n, 0);
                                const pct = total > 0 ? ((ctx.parsed / total) * 100).toFixed(1) : '0.0';
                                return ` ${ctx.label}: ${ctx.parsed.toLocaleString()} (${pct}%)`;
                            },
                        },
                    },
                },
            },
        });
    });
}

function initProfileRangeChart(host) {
    mountChart(host, (canvas, payload) => {
        const formatDec = (n) => Number(n).toLocaleString(undefined, { minimumFractionDigits: 1, maximumFractionDigits: 1 });
        const formatMedian = (n) => (Number.isInteger(Number(n)) ? Number(n).toLocaleString() : formatDec(n));

        const rangePlugin = {
            id: 'ctProfileRangeMarkers',
            afterDatasetsDraw(chart) {
                const { ctx, chartArea, scales } = chart;
                if (!chartArea || !scales.x) return;

                const measureBox = (value, label) => {
                    const x = scales.x.getPixelForValue(value);
                    if (x < chartArea.left - 1 || x > chartArea.right + 1) return null;
                    ctx.save();
                    ctx.font = `600 12px ${FONT_FAMILY}`;
                    const width = ctx.measureText(label).width;
                    ctx.restore();
                    const left = Math.max(chartArea.left, Math.min(x - width / 2, chartArea.right - width));
                    return { x, left, right: left + width, label };
                };

                const drawRefLine = (box, color, dash, labelY) => {
                    if (!box) return;
                    ctx.save();
                    ctx.beginPath();
                    ctx.setLineDash(dash);
                    ctx.lineWidth = 1.5;
                    ctx.strokeStyle = color;
                    ctx.moveTo(box.x, chartArea.top);
                    ctx.lineTo(box.x, chartArea.bottom);
                    ctx.stroke();

                    ctx.setLineDash([]);
                    ctx.font = `600 12px ${FONT_FAMILY}`;
                    ctx.fillStyle = color;
                    ctx.textAlign = 'left';
                    ctx.textBaseline = 'bottom';
                    ctx.fillText(box.label, box.left, labelY);
                    ctx.restore();
                };

                const avgBox = measureBox(payload.cohortMean, `Avg ${formatDec(payload.cohortMean)} d`);
                const hasLimit = payload.statutoryMark !== null && payload.statutoryMark !== undefined;
                const limitBox = hasLimit ? measureBox(payload.statutoryMark, `${payload.statutoryMark}-day mark`) : null;
                const labelsOverlap = Boolean(
                    avgBox && limitBox && avgBox.right + 8 > limitBox.left && limitBox.right + 8 > avgBox.left,
                );

                drawRefLine(avgBox, COLOR_SLATE, [5, 4], chartArea.top - 6);
                drawRefLine(limitBox, COLOR_RED, [4, 3], labelsOverlap ? chartArea.top - 22 : chartArea.top - 6);

                // Draw crisp median circle on every profile row so single-day ranges remain visible.
                const meta = chart.getDatasetMeta(0);
                if (!meta?.data) return;
                ctx.save();
                payload.medians.forEach((median, idx) => {
                    const bar = meta.data[idx];
                    if (!bar) return;
                    const mx = scales.x.getPixelForValue(median);
                    ctx.beginPath();
                    ctx.arc(mx, bar.y, 6, 0, Math.PI * 2);
                    ctx.fillStyle = COLOR_NAVY;
                    ctx.fill();
                    ctx.lineWidth = 2;
                    ctx.strokeStyle = '#ffffff';
                    ctx.stroke();
                });
                ctx.restore();
            },
        };

        new Chart(canvas, {
            type: 'bar',
            data: {
                labels: payload.labels,
                datasets: [
                    {
                        data: payload.ranges,
                        backgroundColor: COLOR_RANGE_FILL,
                        borderColor: COLOR_BLUE,
                        borderWidth: 2,
                        borderSkipped: false,
                        borderRadius: 4,
                        barThickness: 22,
                    },
                ],
            },
            plugins: [rangePlugin],
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                animation: animationConfig,
                layout: {
                    padding: { top: 42, right: 16, bottom: 0, left: 4 },
                },
                interaction: {
                    mode: 'index',
                    axis: 'y',
                    intersect: false,
                },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: COLOR_NAVY,
                        titleFont: { family: FONT_FAMILY, weight: '600' },
                        bodyFont: { family: FONT_FAMILY },
                        padding: 10,
                        callbacks: {
                            title(items) {
                                const idx = items[0]?.dataIndex ?? 0;
                                return `${payload.labels[idx]} (${payload.counts[idx].toLocaleString()} cases · ${formatDec(payload.shares[idx])}%)`;
                            },
                            label(ctx) {
                                const idx = ctx.dataIndex;
                                const [min, max] = payload.ranges[idx];
                                return [
                                    ` Range: ${min.toLocaleString()}–${max.toLocaleString()} days`,
                                    ` Median: ${formatMedian(payload.medians[idx])} days · Mean: ${formatDec(payload.means[idx])} days`,
                                    ` Over 120 days: ${payload.over120[idx].toLocaleString()}`,
                                ];
                            },
                        },
                    },
                },
                scales: {
                    x: {
                        beginAtZero: true,
                        suggestedMax: payload.axisMax,
                        title: {
                            display: true,
                            text: 'Calendar days from docket to FIR',
                            color: COLOR_SLATE,
                            font: { family: FONT_FAMILY, size: 12, weight: '600' },
                        },
                        ticks: {
                            precision: 0,
                            color: COLOR_SLATE,
                            font: { family: FONT_FAMILY, size: 12 },
                        },
                        grid: { color: COLOR_GRID },
                        border: { display: false },
                    },
                    y: {
                        ticks: {
                            color: COLOR_TEXT,
                            font: { family: FONT_FAMILY, size: 13, weight: '600' },
                        },
                        grid: { display: false },
                        border: { display: false },
                    },
                },
            },
        });
    });
}

document.querySelectorAll('[data-ct-chart]').forEach((host) => {
    const type = host.dataset.ctChart;
    if (type === 'flow') initFlowChart(host);
    else if (type === 'outcome') initOutcomeChart(host);
    else if (type === 'profile-range') initProfileRangeChart(host);
});
