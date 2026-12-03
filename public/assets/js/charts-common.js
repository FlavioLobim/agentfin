// AgentFin — base comum dos gráficos (Chart.js): cores, formatos e interações
window.AF = (() => {
    if (!window.Chart) return null;
    const css = getComputedStyle(document.documentElement);
    // Cores validadas para o fundo escuro (contraste e daltonismo)
    const color = {
        text: css.getPropertyValue('--text').trim() || '#e8edf7',
        soft: css.getPropertyValue('--text-soft').trim() || '#9aa6bd',
        grid: 'rgba(255, 255, 255, 0.07)',
        bar: '#338ced',        // série única: azul
        income: '#00a888',     // receitas: verde-água
        expense: '#e76624',    // despesas: laranja
        forecast: '#d28e05',   // previstos / média: amarelo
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
        footerColor: color.soft,
        footerFont: { weight: 'normal', size: 11 },
        padding: 10,
        cornerRadius: 10,
        displayColors: true,
        boxPadding: 4,
    });

    const barStyle = { borderRadius: 4, borderSkipped: 'start', borderWidth: 0, maxBarThickness: 26 };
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

    // Mãozinha no cursor quando o ponto é clicável
    const pointer = (evt, elements) => {
        const t = evt.native && evt.native.target;
        if (t) t.style.cursor = elements.length ? 'pointer' : 'default';
    };

    // Linha vertical no ponto em foco
    const crosshair = {
        id: 'crosshair',
        afterDraw(chart) {
            const a = chart.tooltip && chart.tooltip.getActiveElements();
            if (!a || !a.length) return;
            const x = a[0].element.x, { top, bottom } = chart.chartArea, c = chart.ctx;
            c.save(); c.strokeStyle = 'rgba(255,255,255,0.18)'; c.lineWidth = 1;
            c.beginPath(); c.moveTo(x, top); c.lineTo(x, bottom); c.stroke(); c.restore();
        },
    };

    // Legenda clicável: <div class="chart-legend" data-legend-for="id"><button data-series="0">…
    const bindLegend = (chart, canvasId) => {
        const box = document.querySelector(`[data-legend-for="${canvasId}"]`);
        if (!box) return;
        box.querySelectorAll('button[data-series]').forEach((btn) => {
            const i = Number(btn.dataset.series);
            btn.setAttribute('aria-pressed', 'true');
            btn.title = 'Mostrar/esconder';
            btn.addEventListener('click', () => {
                const visible = chart.isDatasetVisible(i);
                const shown = chart.data.datasets.filter((_, k) => chart.isDatasetVisible(k)).length;
                if (visible && shown <= 1) return; // sempre fica pelo menos uma série
                chart.setDatasetVisibility(i, !visible);
                chart.update();
                btn.setAttribute('aria-pressed', String(!visible));
                btn.classList.toggle('is-off', visible);
            });
        });
    };

    return { color, brl, brlShort, barStyle, valueAxis, labelAxis, pointer, crosshair, bindLegend };
})();
