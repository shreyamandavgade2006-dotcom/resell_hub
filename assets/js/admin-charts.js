/* =============================================================
   ReSell Hub — admin dashboard charts (Chart.js, bundled locally)
   Data is injected by admin/index.php as window.CHART_DATA
   ============================================================= */

(function () {
  if (typeof window.CHART_DATA === 'undefined' || typeof Chart === 'undefined') return;

  var gridColor = 'rgba(30, 32, 70, .07)';
  var tickColor = '#6b7280';

  function baseOptions() {
    return {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: {
        x: { grid: { display: false }, ticks: { color: tickColor } },
        y: { beginAtZero: true, grid: { color: gridColor }, ticks: { color: tickColor, precision: 0 } }
      }
    };
  }

  /* 1 — Listings per category */
  var catCanvas = document.getElementById('catChart');
  if (catCanvas) {
    new Chart(catCanvas, {
      type: 'bar',
      data: {
        labels: CHART_DATA.categories.map(function (c) { return c.label; }),
        datasets: [{
          label: 'Listings',
          data: CHART_DATA.categories.map(function (c) { return c.count; }),
          backgroundColor: 'rgba(79, 70, 229, .75)',
          hoverBackgroundColor: '#4f46e5',
          borderRadius: 8,
          maxBarThickness: 46
        }]
      },
      options: baseOptions()
    });
  }

  /* 2 — New users per week */
  var userCanvas = document.getElementById('userChart');
  if (userCanvas) {
    new Chart(userCanvas, {
      type: 'line',
      data: {
        labels: CHART_DATA.weeks.map(function (w) { return w.label; }),
        datasets: [{
          label: 'New users',
          data: CHART_DATA.weeks.map(function (w) { return w.count; }),
          borderColor: '#0ea5e9',
          backgroundColor: 'rgba(14, 165, 233, .15)',
          fill: true,
          tension: .35,
          pointRadius: 5,
          pointBackgroundColor: '#0ea5e9'
        }]
      },
      options: baseOptions()
    });
  }

  /* 3 — Sold items per month */
  var soldCanvas = document.getElementById('soldChart');
  if (soldCanvas) {
    new Chart(soldCanvas, {
      type: 'bar',
      data: {
        labels: CHART_DATA.months.map(function (m) { return m.label; }),
        datasets: [{
          label: 'Items sold',
          data: CHART_DATA.months.map(function (m) { return m.count; }),
          backgroundColor: 'rgba(16, 185, 129, .75)',
          hoverBackgroundColor: '#10b981',
          borderRadius: 8,
          maxBarThickness: 60
        }]
      },
      options: baseOptions()
    });
  }
})();
