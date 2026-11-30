import {
    ArcElement,
    CategoryScale,
    Chart,
    DoughnutController,
    Filler,
    LinearScale,
    LineController,
    LineElement,
    PointElement,
    Tooltip,
} from 'chart.js';

Chart.register(ArcElement, CategoryScale, DoughnutController, Filler, LinearScale, LineController, LineElement, PointElement, Tooltip);

// Warna diambil dari token tema (CSS variable), bukan ditulis di sini.
const token = (name) => getComputedStyle(document.documentElement).getPropertyValue(`--color-${name}`).trim();

const donut = (config) => ({
    chart: null,
    init() {
        this.chart = new Chart(this.$refs.canvas, {
            type: 'doughnut',
            data: {
                labels: config.labels,
                datasets: [{
                    data: config.values,
                    backgroundColor: config.tones.map(token),
                    borderColor: token('surface'),
                    borderWidth: 2,
                }],
            },
            options: { cutout: '68%', maintainAspectRatio: true, plugins: { legend: { display: false } } },
        });
    },
    destroy() {
        this.chart?.destroy();
    },
});

const line = (config) => ({
    chart: null,
    init() {
        const royal = token('royal');
        this.chart = new Chart(this.$refs.canvas, {
            type: 'line',
            data: {
                labels: config.labels,
                datasets: [{
                    label: config.seriesLabel,
                    data: config.values, // null = celah (data hilang), bukan nol
                    borderColor: royal,
                    backgroundColor: token('light'),
                    pointBackgroundColor: royal,
                    pointRadius: 3,
                    tension: 0.35,
                    fill: true,
                    spanGaps: false,
                }],
            },
            options: {
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: { callbacks: { label: (ctx) => `${ctx.parsed.y}${config.unit}` } },
                },
                scales: {
                    x: { grid: { display: false }, ticks: { color: token('muted') } },
                    y: {
                        min: config.min ?? undefined,
                        max: config.max ?? undefined,
                        grid: { color: token('line') },
                        ticks: { color: token('muted'), callback: (v) => `${v}${config.unit}` },
                    },
                },
            },
        });
    },
    destroy() {
        this.chart?.destroy();
    },
});

const register = () => {
    window.Alpine.data('chartDonut', donut);
    window.Alpine.data('chartLine', line);
};

// Alpine dipasok Livewire; daftar sebelum atau sesudah Alpine mulai.
window.Alpine ? register() : document.addEventListener('alpine:init', register);
