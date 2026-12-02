// AgentFin — gráficos do Início (Chart.js)
(() => {
    const el = document.getElementById('chart-data');
    if (!el || !window.Chart) return;
    const data = JSON.parse(el.textContent);

    // Cores validadas para o fundo escuro (contraste e daltonismo)
    const css = getComputedStyle(document.documentElement);
    const color = {
        text: css.getPropertyValue('--text').trim() || '#e8edf7',
        soft: css.getPropertyValue('--text-soft').trim() || '#9aa6bd',
        grid: 'rgba(255, 255, 255, 0.07)',
        bar: '#338ced',        // série única: azul
        income: '#00a888',     // receitas: verde-água
        expense: '#e76624',    // despesas: laranja
        surface: '#161c28',
    };

    const brl = (v) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
    const brlShort = (v) => (Math.abs(v) >= 1000
        ? 'R$ ' + (v / 1000).toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + ' mil'
        : 'R$ ' + v.toLocaleString('pt-BR', { maximumFractionDigits: 0 }));

    Chart.defaults.color = color.soft;
    Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
    Chart.defaults.font.size = 12;
    Chart.defaults.plugins.legend.display = false;
    Chart.defaults.maintainAspectRatio = false;
    Object.assign(Chart.defaults.plugins.tooltip, {
        backgroundColor: 'rgba(18, 24, 38, 0.95)',
        borderColor: 'rgba(255, 255, 255, 0.15)',
        borderWidth: 1,
        titleColor: color.text,
        bodyColor: color.text,
        padding: 10,
        cornerRadius: 10,
        displayColors: true,
        boxPadding: 4,
    });

    const barStyle = {
        borderRadius: 4,
        borderSkipped: 'start',
        borderWidth: 0,
        maxBarThickness: 26,
    };

    const valueAxis = {
        beginAtZero: true,
        grid: { color: color.grid, drawTicks: false },
        border: { display: false },
        ticks: { callback: (v) => brlShort(v), maxTicksLimit: 4, padding: 6 },
    };
    const labelAxis = {
        grid: { display: false },
        border: { display: false },
        ticks: { color: color.soft, maxRotation: 0, autoSkipPadding: 6 },
    };

    // 1) Gastos por categoria — barras horizontais, ordenadas da maior para a menor
    const cat = document.getElementById('chart-categories');
    if (cat) {
        new Chart(cat, {
            type: 'bar',
            data: {
                labels: data.categories.labels,
                datasets: [{ label: 'Gasto', data: data.categories.values, backgroundColor: color.bar, ...barStyle }],
            },
            options: {
                indexAxis: 'y',
                scales: { x: valueAxis, y: { ...labelAxis, ticks: { color: color.text } } },
                plugins: { tooltip: { displayColors: false, callbacks: { label: (c) => brl(c.parsed.x) } } },
            },
        });
    }

    // 2) Gastos por semana do mês
    const weeks = document.getElementById('chart-weeks');
    if (weeks) {
        new Chart(weeks, {
            type: 'bar',
            data: {
                labels: data.weeks.labels,
                datasets: [{ label: 'Gasto', data: data.weeks.values, backgroundColor: color.bar, ...barStyle }],
            },
            options: {
                scales: { x: labelAxis, y: valueAxis },
                plugins: {
                    tooltip: {
                        displayColors: false,
                        callbacks: { title: (items) => 'Dias ' + items[0].label, label: (c) => brl(c.parsed.y) },
                    },
                },
            },
        });
    }

    // 0) Saldo ao longo do mês — linha (já pago) + linha tracejada (com previstos)
    const daily = document.getElementById('chart-daily');
    if (daily) {
        const ctx = daily.getContext('2d');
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
            label: 'Com previstos', data: data.daily.previsto, borderColor: '#d28e05', borderWidth: 2,
            borderDash: [6, 5], fill: false, tension: 0.3, pointRadius: 0, pointHoverRadius: 5,
            pointHoverBorderWidth: 2, pointHoverBorderColor: color.surface, pointHoverBackgroundColor: '#d28e05',
        });
        new Chart(ctx, {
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
                        callbacks: { label: (c) => ' ' + c.dataset.label + ': ' + brl(c.parsed.y) },
                    },
                },
            },
            plugins: [{
                // linha vertical no ponto em foco
                id: 'crosshair',
                afterDraw(chart) {
                    const a = chart.tooltip && chart.tooltip.getActiveElements();
                    if (!a || !a.length) return;
                    const x = a[0].element.x, { top, bottom } = chart.chartArea, c = chart.ctx;
                    c.save(); c.strokeStyle = 'rgba(255,255,255,0.18)'; c.lineWidth = 1;
                    c.beginPath(); c.moveTo(x, top); c.lineTo(x, bottom); c.stroke(); c.restore();
                },
            }],
        });
    }

    // 3) Receitas × despesas — barras agrupadas por mês (um eixo só)
    const hist = document.getElementById('chart-history');
    if (hist) {
        new Chart(hist, {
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
                scales: { x: { ...labelAxis, ticks: { ...labelAxis.ticks, autoSkip: false, font: { size: 11 } } }, y: valueAxis },
                plugins: { tooltip: { callbacks: { label: (c) => ' ' + c.dataset.label + ': ' + brl(c.parsed.y) } } },
            },
        });
    }
})();
