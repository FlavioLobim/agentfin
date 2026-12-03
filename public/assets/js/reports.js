// AgentFin — gráficos dos Relatórios (Chart.js). Base em charts-common.js.
(() => {
    const el = document.getElementById('report-data');
    const AF = window.AF;
    if (!el || !AF) return;
    const data = JSON.parse(el.textContent);
    const { color, brl, barStyle, valueAxis, labelAxis, pointer } = AF;

    const txUrl = (month, params = {}) => {
        const q = new URLSearchParams({ month, ...params });
        if (data.userId) q.set('user_id', data.userId);
        return '/transactions.php?' + q.toString();
    };

    // 1) Mês a mês: receitas e despesas em barras, saldo em linha (mesmo eixo, mesma unidade)
    const monthly = document.getElementById('chart-monthly');
    if (monthly) {
        const m = data.monthly;
        const chart = new Chart(monthly, {
            data: {
                labels: m.labels,
                datasets: [
                    { type: 'bar', label: 'Receitas', data: m.receitas, backgroundColor: color.income, ...barStyle, maxBarThickness: 18, order: 2 },
                    { type: 'bar', label: 'Despesas', data: m.despesas, backgroundColor: color.expense, ...barStyle, maxBarThickness: 18, order: 2 },
                    {
                        type: 'line', label: 'Saldo', data: m.saldo, borderColor: color.bar, borderWidth: 2, tension: 0.3,
                        pointRadius: 4, pointBackgroundColor: color.bar, pointBorderColor: color.surface, pointBorderWidth: 2,
                        pointHoverRadius: 6, order: 1,
                    },
                ],
            },
            options: {
                datasets: { bar: { categoryPercentage: 0.7, barPercentage: 0.85 } },
                interaction: { mode: 'index', intersect: false },
                onHover: pointer,
                onClick: (evt, els) => {
                    if (!els.length) return;
                    const i = els[0].index;
                    window.location.href = txUrl(m.months[i]);
                },
                scales: {
                    x: { ...labelAxis, ticks: { ...labelAxis.ticks, autoSkip: true, font: { size: 11 } } },
                    y: { ...valueAxis, beginAtZero: true },
                },
                plugins: {
                    tooltip: {
                        callbacks: {
                            label: (c) => ' ' + c.dataset.label + ': ' + brl(c.parsed.y),
                            footer: () => 'Clique para ver os lançamentos do mês',
                        },
                    },
                },
            },
            plugins: [AF.crosshair],
        });
        AF.bindLegend(chart, 'chart-monthly');
    }

    const cats = data.categories;
    const trendCanvas = document.getElementById('chart-trend');
    let trendChart = null;
    let selected = 0;
    const barColor = cats.tipo === 'receita' ? color.income : color.bar;
    const barHover = cats.tipo === 'receita' ? '#22c3a2' : '#5aa3f2';

    // 3) Evolução da categoria escolhida, com a linha da média
    const showTrend = (i) => {
        if (!trendCanvas || !cats.months[i]) return;
        selected = i;
        const values = cats.months[i];
        const avg = values.reduce((a, b) => a + b, 0) / (values.length || 1);
        document.getElementById('trend-name').textContent = cats.labels[i];
        document.getElementById('trend-meta').textContent =
            'Total ' + brl(cats.values[i]) + ' · média ' + brl(avg) + ' por mês · clique num mês para ver os lançamentos';
        const select = document.getElementById('trend-select');
        if (select) select.value = String(i);

        if (trendChart) {
            trendChart.data.datasets[0].data = values;
            trendChart.data.datasets[1].data = values.map(() => avg);
            trendChart.update();
        } else {
            trendChart = new Chart(trendCanvas, {
                data: {
                    labels: data.monthLabels,
                    datasets: [
                        { type: 'bar', label: 'No mês', data: values, backgroundColor: barColor, hoverBackgroundColor: barHover, ...barStyle, order: 2 },
                        {
                            type: 'line', label: 'Média', data: values.map(() => avg), borderColor: color.forecast,
                            borderWidth: 2, borderDash: [6, 5], pointRadius: 0, pointHoverRadius: 0, order: 1,
                        },
                    ],
                },
                options: {
                    interaction: { mode: 'index', intersect: false },
                    onHover: pointer,
                    onClick: (evt, els) => {
                        if (!els.length) return;
                        window.location.href = txUrl(data.monthKeys[els[0].index], { type: cats.tipo, category_id: cats.ids[selected] });
                    },
                    scales: { x: { ...labelAxis, ticks: { ...labelAxis.ticks, font: { size: 11 } } }, y: valueAxis },
                    plugins: {
                        tooltip: {
                            callbacks: {
                                label: (c) => ' ' + c.dataset.label + ': ' + brl(c.parsed.y),
                                footer: () => 'Clique para ver os lançamentos',
                            },
                        },
                    },
                },
            });
        }
    };

    // 2) Total por categoria; clique escolhe a categoria da evolução
    const catbars = document.getElementById('chart-catbars');
    let catChart = null;
    if (catbars) {
        const n = Math.min(cats.labels.length, 12);
        const total = cats.values.reduce((a, b) => a + b, 0) || 1;
        const colors = () => cats.labels.slice(0, n).map((_, i) => (i === selected ? barColor : barColor + '80'));
        catChart = new Chart(catbars, {
            type: 'bar',
            data: {
                labels: cats.labels.slice(0, n),
                datasets: [{ label: 'Total', data: cats.values.slice(0, n), backgroundColor: colors(), hoverBackgroundColor: barHover, ...barStyle }],
            },
            options: {
                indexAxis: 'y',
                onHover: pointer,
                onClick: (evt, els) => {
                    if (!els.length) return;
                    showTrend(els[0].index);
                    catChart.data.datasets[0].backgroundColor = colors();
                    catChart.update('none');
                    const box = document.querySelector('.area-cattrend');
                    if (box && window.innerWidth < 992) box.scrollIntoView({ behavior: 'smooth', block: 'center' });
                },
                scales: { x: valueAxis, y: { ...labelAxis, ticks: { color: color.text } } },
                plugins: {
                    tooltip: {
                        displayColors: false,
                        callbacks: {
                            label: (c) => brl(c.parsed.x) + ' · ' + (c.parsed.x * 100 / total).toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + '%',
                            footer: () => 'Clique para ver a evolução',
                        },
                    },
                },
            },
        });
    }

    const select = document.getElementById('trend-select');
    if (select) {
        select.addEventListener('change', () => {
            showTrend(Number(select.value));
            if (catChart) {
                catChart.data.datasets[0].backgroundColor = cats.labels.slice(0, catChart.data.labels.length)
                    .map((_, i) => (i === selected ? barColor : barColor + '80'));
                catChart.update('none');
            }
        });
    }
    showTrend(0);
})();
