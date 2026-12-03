// AgentFin — gráficos do Início (Chart.js). Base em charts-common.js.
(() => {
    const el = document.getElementById('chart-data');
    const AF = window.AF;
    if (!el || !AF) return;
    const data = JSON.parse(el.textContent);
    const { color, brl, barStyle, valueAxis, labelAxis, pointer } = AF;

    // Abre a lista de lançamentos com filtros
    const goTx = (params) => {
        const q = new URLSearchParams({ month: data.month, ...params });
        if (data.userId) q.set('user_id', data.userId);
        window.location.href = '/transactions.php?' + q.toString();
    };
    const clickHint = 'Clique para ver os lançamentos';

    // 0) Saldo ao longo do mês — linha (já pago) + linha tracejada (com previstos)
    const daily = document.getElementById('chart-daily');
    if (daily) {
        const fill = (chart) => {
            const { ctx: c, chartArea } = chart;
            if (!chartArea) return 'transparent';
            const g = c.createLinearGradient(0, chartArea.top, 0, chartArea.bottom);
            g.addColorStop(0, 'rgba(51, 140, 237, 0.32)');
            g.addColorStop(1, 'rgba(51, 140, 237, 0)');
            return g;
        };
        const datasets = [];
        if (data.daily.showPago) {
            datasets.push({
                label: 'Já pago', data: data.daily.pago, borderColor: color.bar, borderWidth: 2,
                backgroundColor: (c) => fill(c.chart), fill: 'origin', tension: 0.3,
                pointRadius: 0, pointHoverRadius: 5, pointHoverBorderWidth: 2, pointHoverBorderColor: color.surface,
                pointHoverBackgroundColor: color.bar, spanGaps: false,
            });
        }
        if (data.daily.showPrevisto) datasets.push({
            label: 'Com previstos', data: data.daily.previsto, borderColor: color.forecast, borderWidth: 2,
            borderDash: [6, 5], fill: false, tension: 0.3, pointRadius: 0, pointHoverRadius: 5,
            pointHoverBorderWidth: 2, pointHoverBorderColor: color.surface, pointHoverBackgroundColor: color.forecast,
        });
        const chart = new Chart(daily, {
            type: 'line',
            data: { labels: data.daily.labels, datasets },
            options: {
                interaction: { mode: 'index', intersect: false },
                scales: {
                    x: { ...labelAxis, ticks: { ...labelAxis.ticks, maxTicksLimit: 8, autoSkip: true } },
                    y: { ...valueAxis, beginAtZero: false, grace: '5%' },
                },
                plugins: {
                    tooltip: {
                        filter: (item) => item.parsed.y !== null,
                        callbacks: {
                            title: (items) => 'Dia ' + items[0].label,
                            label: (c) => ' ' + c.dataset.label + ': ' + brl(c.parsed.y),
                        },
                    },
                },
            },
            plugins: [AF.crosshair],
        });
        AF.bindLegend(chart, 'chart-daily');
    }

    // 1) Gastos por categoria — barras horizontais; clique abre os lançamentos da categoria
    const cat = document.getElementById('chart-categories');
    if (cat) {
        const total = data.categories.values.reduce((a, b) => a + b, 0) || 1;
        new Chart(cat, {
            type: 'bar',
            data: {
                labels: data.categories.labels,
                datasets: [{
                    label: 'Gasto', data: data.categories.values, backgroundColor: color.bar,
                    hoverBackgroundColor: '#5aa3f2', ...barStyle,
                }],
            },
            options: {
                indexAxis: 'y',
                onHover: pointer,
                onClick: (evt, els) => {
                    if (els.length) goTx({ type: 'despesa', category_id: data.categories.ids[els[0].index] });
                },
                scales: { x: valueAxis, y: { ...labelAxis, ticks: { color: color.text } } },
                plugins: {
                    tooltip: {
                        displayColors: false,
                        callbacks: {
                            label: (c) => brl(c.parsed.x) + ' · ' + Math.round(c.parsed.x * 100 / total) + '% do mês',
                            footer: () => clickHint,
                        },
                    },
                },
            },
        });
    }

    // 2) Gastos por semana do mês; clique abre os lançamentos daquela semana
    const weeks = document.getElementById('chart-weeks');
    if (weeks) {
        new Chart(weeks, {
            type: 'bar',
            data: {
                labels: data.weeks.labels,
                datasets: [{
                    label: 'Gasto', data: data.weeks.values, backgroundColor: color.bar,
                    hoverBackgroundColor: '#5aa3f2', ...barStyle,
                }],
            },
            options: {
                onHover: pointer,
                onClick: (evt, els) => {
                    if (els.length) goTx({ type: 'despesa', week: els[0].index + 1 });
                },
                scales: { x: labelAxis, y: valueAxis },
                plugins: {
                    tooltip: {
                        displayColors: false,
                        callbacks: {
                            title: (items) => 'Dias ' + items[0].label,
                            label: (c) => brl(c.parsed.y),
                            footer: () => clickHint,
                        },
                    },
                },
            },
        });
    }

    // 3) Receitas × despesas — barras agrupadas por mês; clique abre o Início daquele mês
    const hist = document.getElementById('chart-history');
    if (hist) {
        const chart = new Chart(hist, {
            type: 'bar',
            data: {
                labels: data.history.labels,
                datasets: [
                    { label: 'Receitas', data: data.history.receitas, backgroundColor: color.income, ...barStyle, maxBarThickness: 14 },
                    { label: 'Despesas', data: data.history.despesas, backgroundColor: color.expense, ...barStyle, maxBarThickness: 14 },
                ],
            },
            options: {
                datasets: { bar: { categoryPercentage: 0.7, barPercentage: 0.85 } },
                interaction: { mode: 'index', intersect: false },
                onHover: pointer,
                onClick: (evt, els) => {
                    if (!els.length) return;
                    const q = new URLSearchParams({ month: data.history.months[els[0].index] });
                    if (data.userId) q.set('user_id', data.userId);
                    window.location.href = '/dashboard.php?' + q.toString();
                },
                scales: { x: { ...labelAxis, ticks: { ...labelAxis.ticks, autoSkip: false, font: { size: 11 } } }, y: valueAxis },
                plugins: {
                    tooltip: {
                        callbacks: {
                            label: (c) => ' ' + c.dataset.label + ': ' + brl(c.parsed.y),
                            footer: (items) => {
                                const r = data.history.receitas[items[0].dataIndex], d = data.history.despesas[items[0].dataIndex];
                                return 'Saldo: ' + brl(r - d) + '\nClique para abrir este mês';
                            },
                        },
                    },
                },
            },
        });
        AF.bindLegend(chart, 'chart-history');
    }
})();
