/* Musawo dashboard home: Chart.js charts from window.MUSAWO. */
(function () {
    'use strict';
    var data = window.MUSAWO || {};
    if (typeof Chart === 'undefined' || !data.labels) { return; }
    var teal = '#0f766e';
    Chart.defaults.font.family = 'system-ui, -apple-system, "Segoe UI", Roboto, sans-serif';
    Chart.defaults.color = '#44524f';

    new Chart(document.getElementById('chart-cases'), {
        type: 'bar',
        data: { labels: data.labels, datasets: [{ label: 'Cases', data: data.counts, backgroundColor: teal, borderRadius: 4 }] },
        options: { plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } }, x: { grid: { display: false } } } }
    });
    new Chart(document.getElementById('chart-severity'), {
        type: 'doughnut',
        data: { labels: ['Critical', 'Urgent', 'Moderate', 'Low'], datasets: [{ data: data.severity, backgroundColor: ['#dc2626', '#f59e0b', '#0ea5e9', '#94a3b8'] }] },
        options: { plugins: { legend: { position: 'bottom' } }, cutout: '60%' }
    });
    new Chart(document.getElementById('chart-response'), {
        type: 'line',
        data: { labels: data.labels, datasets: [{ label: 'Average seconds', data: data.response, borderColor: teal, backgroundColor: 'rgba(15,118,110,.12)', fill: true, tension: .3, spanGaps: true, pointRadius: 3 }] },
        options: { plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true }, x: { grid: { display: false } } } }
    });
})();
