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
const COLOR_SLATE = '#64748b';
const COLOR_PENDING = '#cbd5e1';
const COLOR_GRID = '#e6ecf3';
const COLOR_TEXT = '#2d3748';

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

function initProfileMetricChart(host) {
    mountChart(host, (canvas, payload) => {
        const colors = payload.values.map((_, idx) => (
            idx === payload.values.length - 1 ? COLOR_SLATE : [COLOR_NAVY, COLOR_BLUE, '#4a6fa5'][idx % 3]
        ));

        new Chart(canvas, {
            type: 'bar',
            data: {
                labels: payload.labels,
                datasets: [
                    {
                        data: payload.values,
                        backgroundColor: colors,
                        borderRadius: 4,
                        barThickness: 22,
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
                        suggestedMax: payload.suggestedMax ?? undefined,
                        ticks: {
                            color: COLOR_SLATE,
                            font: { family: FONT_FAMILY, size: 12 },
                        },
                        grid: { color: COLOR_GRID },
                        border: { display: false },
                    },
                    y: {
                        ticks: {
                            color: COLOR_TEXT,
                            font: { family: FONT_FAMILY, size: 12, weight: '600' },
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
    else if (type === 'profile-metric') initProfileMetricChart(host);
});
