import { BarChart, LineChart, PieChart } from 'echarts/charts';
import { DataZoomComponent, GridComponent, LegendComponent, ToolboxComponent, TooltipComponent } from 'echarts/components';
import * as echarts from 'echarts/core';
import { CanvasRenderer } from 'echarts/renderers';

echarts.use([BarChart, LineChart, PieChart, DataZoomComponent, GridComponent, LegendComponent, ToolboxComponent, TooltipComponent, CanvasRenderer]);

const selectors = '[data-budget-overview-chart], [data-budget-platform-chart], [data-budget-history-chart], [data-google-ads-chart], [data-meta-ads-chart]';
const colors = ['#8b35ff', '#20c7c7'];
const googleAdsColors = ['#17c3b2', '#b276ff', '#fb7185', '#fbbf24', '#60a5fa', '#a3e635', '#f472b6', '#22d3ee'];
const mountedChartElements = new Set();

function parseData(element) {
    try { return JSON.parse(element.dataset.chart || '[]'); } catch { return null; }
}

function renderOverview(element, instance) {
    const rows = parseData(element);
    if (!Array.isArray(rows)) return;
    const shares = new Map(rows.map((row) => [row.name, Number(row.share_percent || 0)]));
    instance.setOption({
        color: colors,
        tooltip: { trigger: 'item', formatter: (item) => `${item.name}<br>${Number(item.value || 0).toLocaleString('es-CO')} · ${Number(item.percent || 0).toFixed(1)}%` },
        legend: {
            bottom: 0,
            textStyle: { color: '#e8ddff' },
            formatter: (name) => `${name} · ${(shares.get(name) || 0).toFixed(1)}%`,
        },
        series: [{
            type: 'pie',
            radius: ['48%', '72%'],
            center: ['50%', '43%'],
            avoidLabelOverlap: true,
            itemStyle: { borderColor: '#35155c', borderWidth: 3 },
            label: { show: true, color: '#fff', formatter: '{b}\n{d}%', fontWeight: 700 },
            data: rows.map((row) => ({ name: row.name, value: Number(row.value || 0) })),
        }],
    }, true);
}

function renderPlatform(element, instance) {
    const row = parseData(element);
    if (!row || typeof row !== 'object') return;
    const budgetName = `Presupuesto · ${(Number(row.budget_share_percent || 0)).toFixed(1)}% del total`;
    const spendName = `Inversión · ${(Number(row.spend_share_percent || 0)).toFixed(1)}% del total`;
    const execution = row.execution_percent === null || row.execution_percent === undefined
        ? 'Sin presupuesto'
        : `${Number(row.execution_percent).toFixed(1)}% del presupuesto`;

    instance.setOption({
        color: colors,
        tooltip: {
            trigger: 'axis',
            axisPointer: { type: 'shadow' },
            formatter: (items) => `${row.name} · ${row.currency}<br>${items.map((item) => `${item.seriesName.split(' · ')[0]}: ${Number(item.value || 0).toLocaleString('es-CO')} ${row.currency}`).join('<br>')}<br>Ejecución: ${execution}`,
        },
        legend: { top: 0, textStyle: { color: '#e8ddff' } },
        grid: { left: 20, right: 28, top: 42, bottom: 28, containLabel: true },
        xAxis: { type: 'value', axisLabel: { color: '#d8c8ff' }, splitLine: { lineStyle: { color: '#ffffff1c' } } },
        yAxis: { type: 'category', data: [`${row.name} · ${row.currency}`], axisLabel: { color: '#f4edff' }, axisLine: { lineStyle: { color: '#ffffff30' } } },
        series: [
            { name: budgetName, type: 'bar', data: [Number(row.budget || 0)], barMaxWidth: 25, itemStyle: { borderRadius: [0, 5, 5, 0] } },
            {
                name: spendName,
                type: 'bar',
                data: [Number(row.spend || 0)],
                barMaxWidth: 25,
                itemStyle: { borderRadius: [0, 5, 5, 0] },
                label: { show: true, position: 'right', color: '#fff', formatter: execution, fontWeight: 700 },
            },
        ],
    }, true);
}

function renderHistory(element, instance) {
    const chart = parseData(element);
    if (!chart || !Array.isArray(chart.months)) return;
    const labels = chart.months.map((month) => {
        const date = new Date(`${month}-01T12:00:00`);
        return new Intl.DateTimeFormat('es-CO', { month: 'short', year: '2-digit' }).format(date);
    });
    const formatter = element.hasAttribute('data-whole-amounts')
        ? new Intl.NumberFormat('es-CO', { maximumFractionDigits: 0, useGrouping: 'always' })
        : new Intl.NumberFormat('es-CO', { maximumFractionDigits: 2 });
    const formatMoney = (value) => formatter.format(Number(value || 0));

    instance.setOption({
        color: ['#5b7cfa', '#a8d82b'],
        tooltip: {
            trigger: 'axis',
            axisPointer: { type: 'line', lineStyle: { color: '#ffffff70', type: 'dashed' } },
            formatter: (items) => `${items[0]?.axisValueLabel || ''}<br>${items.map((item) => `${item.marker}${item.seriesName}: ${formatMoney(item.value)} ${chart.currency}`).join('<br>')}`,
        },
        legend: { bottom: 28, textStyle: { color: '#e8ddff' }, data: ['Presupuesto', 'Inversión gastada'] },
        toolbox: {
            right: 4,
            iconStyle: { borderColor: '#cbb9ff' },
            feature: { dataZoom: { yAxisIndex: 'none' }, restore: {}, saveAsImage: {} },
        },
        grid: { left: 28, right: 24, top: 48, bottom: 76, containLabel: true },
        dataZoom: [{ type: 'inside', xAxisIndex: 0 }, { type: 'slider', xAxisIndex: 0, height: 14, bottom: 4, borderColor: '#ffffff20', textStyle: { color: '#d8c8ff' } }],
        xAxis: {
            type: 'category',
            boundaryGap: false,
            data: labels,
            axisLine: { lineStyle: { color: '#ffffff45' } },
            axisTick: { show: false },
            axisLabel: { color: '#d8c8ff', hideOverlap: true },
        },
        yAxis: {
            type: 'value',
            axisLabel: { color: '#d8c8ff', formatter: formatMoney },
            splitLine: { lineStyle: { color: '#ffffff1c' } },
        },
        series: [
            { name: 'Presupuesto', type: 'line', smooth: 0.25, showSymbol: true, symbol: 'circle', symbolSize: 8, lineStyle: { width: 3 }, itemStyle: { color: '#5b7cfa' }, data: chart.budget },
            { name: 'Inversión gastada', type: 'line', smooth: 0.25, showSymbol: true, symbol: 'circle', symbolSize: 8, lineStyle: { width: 3 }, itemStyle: { color: '#a8d82b' }, data: chart.spend },
        ],
    }, true);
}

function formatChartNumber(value, digits = 0) {
    return Number(value || 0).toLocaleString('es-CO', { maximumFractionDigits: digits, minimumFractionDigits: digits });
}

function formatConversionCount(value) {
    const numeric = Number(value || 0);
    return formatChartNumber(numeric, Number.isInteger(numeric) ? 0 : 2);
}

function formatChartDate(value) {
    const date = new Date(`${value}T12:00:00`);
    return Number.isNaN(date.getTime()) ? value : new Intl.DateTimeFormat('es-CO', { day: '2-digit', month: 'short' }).format(date);
}

function renderGoogleAdsChart(element, instance, override = null) {
    const base = override || parseData(element);
    const chartSnapshot = override ? JSON.stringify(override) : (element.dataset.chart || '');
    if (element.dataset.renderedChart === chartSnapshot) return;
    const type = element.dataset.googleAdsChart;

    if (type === 'locations-pie') {
        const totals = new Map();
        (base.rows || []).forEach((row) => totals.set(row.name, (totals.get(row.name) || 0) + Number(row.value || 0)));
        const rows = [...totals.entries()].map(([name, value]) => ({ name, value }));
        const total = rows.reduce((sum, row) => sum + row.value, 0);
        instance.setOption({
            color: googleAdsColors,
            tooltip: { trigger: 'item', confine: true, formatter: (item) => `${item.name}<br>${formatConversionCount(item.value)} conversiones · ${formatChartNumber(item.percent, 1)}%` },
            legend: {
                type: 'scroll',
                orient: 'horizontal',
                bottom: 0,
                left: 8,
                right: 8,
                selectedMode: true,
                textStyle: { color: 'rgba(255,255,255,.78)' },
                formatter: (name) => {
                    const value = rows.find((row) => row.name === name)?.value || 0;
                    return `${name} · ${total ? (value / total * 100).toFixed(1) : '0.0'}%`;
                },
            },
            series: [{
                name: 'Conversiones por ubicación',
                type: 'pie',
                radius: ['35%', '63%'],
                center: ['50%', '42%'],
                avoidLabelOverlap: true,
                itemStyle: { borderColor: '#24113d', borderWidth: 3, borderRadius: 4 },
                label: { show: true, color: '#fff', formatter: '{b}\n{d}%', fontWeight: 600, fontSize: 11 },
                labelLine: { show: true, lineStyle: { color: 'rgba(255,255,255,.45)' } },
                emphasis: { scale: true, scaleSize: 8 },
                data: rows,
            }],
        }, true);
        element.dataset.renderedChart = chartSnapshot;
        return;
    }

    const days = Array.isArray(base.days) ? base.days : [];
    const currency = base.currency || element.dataset.chartKey || '';
    const dates = days.map((day) => formatChartDate(day.date));
    if (type === 'conversions-cost') {
        const conversionSeries = Array.isArray(base.conversionSeries) ? base.conversionSeries : [];
        const conversionLabel = base.conversionLabel || 'Conversiones';
        const segments = conversionSeries.length ? conversionSeries : [{ name: conversionLabel, data: days.map((day) => Number(day.conversions || 0)) }];
        const conversions = dates.map((_, index) => segments.reduce((sum, segment) => sum + Number(segment.data?.[index] || 0), 0));
        const cpa = days.map((day, index) => conversions[index] > 0 ? Number(day.cost || 0) / conversions[index] : 0);
        const totalSeriesName = '__total_conversion_labels__';
        const segmentColors = ['#16c4b3', '#2dd4bf', '#0f9f92', '#5eead4', '#0f766e', '#34d399', '#10b981', '#99f6e4', '#14b8a6', '#6ee7b7'];
        const visibleTotal = (selected = {}) => dates.map((_, index) => segments.reduce((sum, segment) => selected[segment.name] === false ? sum : sum + Number(segment.data?.[index] || 0), 0));
        const initialTotals = visibleTotal();
        element.__googleAdsConversionState = { segments, totalSeriesName, dates, costs: days.map((day) => Number(day.cost || 0)), visibleTotals: initialTotals };
        if (!element.__googleAdsTotalLegendListener) {
            element.__googleAdsTotalLegendListener = true;
            instance.on('legendselectchanged', (event) => {
                const state = element.__googleAdsConversionState;
                if (!state) return;
                const totals = state.dates.map((_, index) => state.segments.reduce((sum, segment) => event.selected?.[segment.name] === false ? sum : sum + Number(segment.data?.[index] || 0), 0));
                state.visibleTotals = totals;
                instance.setOption({ series: [
                    { name: state.totalSeriesName, data: Array(state.dates.length).fill(0), label: { formatter: (item) => totals[item.dataIndex] ? formatConversionCount(totals[item.dataIndex]) : '' } },
                    { name: 'Coste/conv.', data: totals.map((value, index) => value > 0 ? state.costs[index] / value : 0) },
                ] });
            });
        }
        instance.setOption({
            color: [...segmentColors, '#b276ff'],
            tooltip: {
                trigger: 'axis',
                confine: true,
                axisPointer: { type: 'cross', crossStyle: { color: '#d8c8ff' } },
                formatter: (items) => {
                    const index = items[0]?.dataIndex ?? 0;
                    const day = days[index] || {};
                    return [`<strong>${dates[index] || ''}</strong>`,
                        `Inversión: ${formatChartNumber(day.cost, 2)} ${currency}`,
                        `Conversiones: ${formatConversionCount(element.__googleAdsConversionState?.visibleTotals?.[index] ?? conversions[index] ?? 0)}`,
                        ...items.filter((item) => item.seriesName !== totalSeriesName).map((item) => `${item.marker}${item.seriesName}: ${item.seriesName === 'Coste/conv.' ? `${formatChartNumber(item.value, 2)} ${currency}` : `${formatConversionCount(item.value)} conversiones`}`),
                    ].join('<br>');
                },
            },
            legend: { type: 'scroll', top: 8, left: 12, right: 12, selectedMode: true, textStyle: { color: 'rgba(255,255,255,.82)' }, data: [...segments.map((segment) => segment.name), 'Coste/conv.'] },
            dataZoom: [{ type: 'inside', xAxisIndex: 0, filterMode: 'none' }, { type: 'slider', xAxisIndex: 0, height: 12, bottom: 6, borderColor: '#ffffff20', textStyle: { color: '#d8c8ff' } }],
            grid: { left: 48, right: 72, top: 58, bottom: 72, containLabel: true },
            xAxis: { type: 'category', data: dates, axisLabel: { color: 'rgba(255,255,255,.7)', hideOverlap: true }, axisLine: { lineStyle: { color: '#ffffff35' } }, axisTick: { show: false } },
            yAxis: [
                { type: 'value', name: 'Conversiones', minInterval: 1, axisLabel: { color: 'rgba(255,255,255,.68)' }, nameTextStyle: { color: 'rgba(255,255,255,.62)' }, splitLine: { lineStyle: { color: '#ffffff18' } } },
                { type: 'value', name: `Coste/conv. (${currency})`, position: 'right', axisLabel: { color: 'rgba(255,255,255,.68)', formatter: (value) => formatChartNumber(value) }, nameTextStyle: { color: 'rgba(255,255,255,.62)' }, splitLine: { show: false } },
            ],
            series: [
                ...segments.map((segment, index) => ({ name: segment.name, type: 'bar', stack: 'daily-conversions', yAxisIndex: 0, data: segment.data || [], barMaxWidth: 30, itemStyle: { color: segmentColors[index % segmentColors.length] }, emphasis: { focus: 'series' } })),
                { name: totalSeriesName, type: 'bar', stack: 'daily-conversions', yAxisIndex: 0, data: Array(dates.length).fill(0), barMaxWidth: 30, silent: true, tooltip: { show: false }, legendHoverLink: false, itemStyle: { color: 'transparent' }, label: { show: true, position: 'top', distance: 5, color: '#fff', fontWeight: 700, fontSize: 10, formatter: (item) => initialTotals[item.dataIndex] ? formatConversionCount(initialTotals[item.dataIndex]) : '' } },
                { name: 'Coste/conv.', type: 'line', yAxisIndex: 1, data: cpa, smooth: 0.2, showSymbol: true, symbol: 'circle', symbolSize: 7, lineStyle: { width: 3, color: '#b276ff' }, itemStyle: { color: '#b276ff' }, emphasis: { focus: 'series' } },
            ],
        }, true);
        element.dataset.renderedChart = chartSnapshot;
        return;
    }

    if (type === 'spend-line') {
        instance.setOption({
            color: ['#b276ff'],
            tooltip: {
                trigger: 'axis',
                confine: true,
                axisPointer: { type: 'line', lineStyle: { color: '#ffffff75', type: 'dashed' } },
                formatter: (items) => {
                    const item = items[0];
                    const day = days[item?.dataIndex ?? 0] || {};
                    return `<strong>${dates[item?.dataIndex ?? 0] || ''}</strong><br>${item?.marker || ''}Inversión: ${formatChartNumber(day.cost, 2)} ${currency}`;
                },
            },
            legend: { top: 8, right: 12, selectedMode: true, textStyle: { color: 'rgba(255,255,255,.82)' }, data: ['Inversión'] },
            dataZoom: [{ type: 'inside', xAxisIndex: 0 }, { type: 'slider', xAxisIndex: 0, height: 12, bottom: 6, borderColor: '#ffffff20', textStyle: { color: '#d8c8ff' } }],
            grid: { left: 54, right: 26, top: 54, bottom: 72, containLabel: true },
            xAxis: { type: 'category', boundaryGap: false, data: dates, axisLabel: { color: 'rgba(255,255,255,.7)', hideOverlap: true }, axisLine: { lineStyle: { color: '#ffffff35' } }, axisTick: { show: false } },
            yAxis: { type: 'value', name: `Inversión (${currency})`, axisLabel: { color: 'rgba(255,255,255,.68)', formatter: (value) => formatChartNumber(value) }, nameTextStyle: { color: 'rgba(255,255,255,.62)' }, splitLine: { lineStyle: { color: '#ffffff18' } } },
            series: [{ name: 'Inversión', type: 'line', data: days.map((day) => Number(day.cost || 0)), smooth: 0.25, showSymbol: true, symbol: 'circle', symbolSize: 7, lineStyle: { width: 3, color: '#b276ff' }, itemStyle: { color: '#b276ff' }, areaStyle: { color: 'rgba(178,118,255,.12)' }, emphasis: { focus: 'series', scale: 1.4 } }],
        }, true);
        element.dataset.renderedChart = chartSnapshot;
    }
}

function updateGoogleAdsCharts(payload) {
    document.querySelectorAll('[data-google-ads-chart]').forEach((element) => {
        const instance = echarts.getInstanceByDom(element) || echarts.init(element);
        if (element.dataset.googleAdsChart === 'locations-pie') {
            element.dataset.chart = JSON.stringify({ rows: payload.locations || [] });
            element.dataset.renderedChart = '';
            renderGoogleAdsChart(element, instance);
            return;
        }
        const currency = element.dataset.chartKey;
        // Update even when a filter returns no rows. Leaving the previous option
        // in place made charts look stale or blank after Livewire morphs.
        const days = payload.days?.[currency] || [];
        element.dataset.chart = JSON.stringify({ currency, days, conversionLabel: payload.conversionLabel, conversionSeries: payload.conversionSeries?.[currency] || [] });
        element.dataset.renderedChart = '';
        renderGoogleAdsChart(element, instance);
        instance.resize();
    });
}

function updateMetaAdsCharts(payload) {
    document.querySelectorAll('[data-meta-ads-chart]').forEach((element) => {
        const instance = echarts.getInstanceByDom(element) || echarts.init(element);
        const currency = element.dataset.chartKey;
        const days = (payload.days?.[currency] || []).map((day) => ({ ...day, cost: Number(day.spend || 0) }));
        element.dataset.chart = JSON.stringify({ currency, days, conversionSeries: payload.conversionSeries?.[currency] || [] });
        element.dataset.renderedChart = '';
        renderGoogleAdsChart(element, instance);
        instance.resize();
    });
}

export function renderBudgetCharts(root = document) {
    mountedChartElements.forEach((element) => {
        if (!element.isConnected) {
            echarts.getInstanceByDom(element)?.dispose();
            mountedChartElements.delete(element);
        }
    });
    const elements = [...(root.matches?.(selectors) ? [root] : []), ...root.querySelectorAll(selectors)];
    elements.forEach((element) => {
        const instance = echarts.getInstanceByDom(element) || echarts.init(element);
        mountedChartElements.add(element);
        if (element.matches('[data-budget-overview-chart]')) renderOverview(element, instance);
        else if (element.matches('[data-budget-history-chart]')) renderHistory(element, instance);
        else if (element.matches('[data-google-ads-chart]')) renderGoogleAdsChart(element, instance);
        else renderPlatform(element, instance);
    });
}

export function disposeBudgetCharts() {
    mountedChartElements.forEach((element) => echarts.getInstanceByDom(element)?.dispose());
    mountedChartElements.clear();
    document.querySelectorAll(selectors).forEach((element) => echarts.getInstanceByDom(element)?.dispose());
}

window.addEventListener('resize', () => {
    document.querySelectorAll(selectors).forEach((element) => echarts.getInstanceByDom(element)?.resize());
});

let googleAdsChartEventsRegistered = false;
function registerGoogleAdsChartEvents() {
    if (googleAdsChartEventsRegistered || !window.Livewire?.on) return;
    window.Livewire.on('google-ads-performance-charts-updated', (event) => {
        const payload = event?.charts || event?.detail?.charts || event?.detail || event;
        // The event can be delivered adjacent to Livewire's DOM morph. Wait for
        // the morph to settle so chart nodes and their ECharts instances agree.
        window.requestAnimationFrame(() => window.requestAnimationFrame(() => updateGoogleAdsCharts(payload || {})));
    });
    window.Livewire.on('meta-ads-performance-charts-updated', (event) => {
        const payload = event?.charts || event?.detail?.charts || event?.detail || event;
        window.requestAnimationFrame(() => window.requestAnimationFrame(() => updateMetaAdsCharts(payload || {})));
    });
    googleAdsChartEventsRegistered = true;
}

registerGoogleAdsChartEvents();
document.addEventListener('livewire:init', registerGoogleAdsChartEvents);
