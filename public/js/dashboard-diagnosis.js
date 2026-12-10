(() => {
    function initialize() {
        const source = document.getElementById('dashboardDiagnosisData');
        if (!source) return;
        const disclosure = source.closest('details');
        if (disclosure && !disclosure.open) {
            disclosure.addEventListener('toggle', initialize, { once: true });
            return;
        }
        const data = JSON.parse(source.textContent);
        const render = (id, options) => {
            const element = document.getElementById(id);
            if (!element) return;
            if (typeof ApexCharts === 'undefined') {
                element.textContent = 'The chart could not load. Reload the page or view the available counts below.';
                return;
            }
            new ApexCharts(element, {
                chart: { height: 310, toolbar: { show: false }, type: 'line', fontFamily: 'inherit' },
                colors: ['#2563eb', '#0f766e'],
                dataLabels: { enabled: false },
                yaxis: { min: 0, forceNiceScale: true, decimalsInFloat: 0 },
                legend: { position: 'bottom' },
                grid: { borderColor: '#e2e8f0' },
                ...(disclosure ? { responsive: [{ breakpoint: 768, options: { chart: { height: 220 } } }] } : {}),
                ...options,
            }).render();
        };
        render('dashboardDiagnosisRanking', {
            chart: { type: 'bar', height: 310, toolbar: { show: false } },
            series: [{ name: 'Diagnosis records', data: data.rankingRecords }],
            xaxis: { categories: data.rankingLabels },
            plotOptions: { bar: { horizontal: true, borderRadius: 4 } },
            dataLabels: { enabled: true },
        });
        render('dashboardDiagnosisMonthly', {
            series: [
                { name: 'Diagnosis records', data: data.monthlyRecords },
                { name: 'Distinct citizens', data: data.monthlyCitizens },
            ],
            xaxis: { categories: data.monthlyLabels, labels: { rotate: -35 } },
            stroke: { width: 3, curve: 'straight' },
            markers: { size: 4 },
            tooltip: { shared: true, intersect: false },
        });
        if (data.forecast.available) {
            render('dashboardDiagnosisForecast', {
                series: [
                    { name: 'Recorded (completed months)', data: data.observed },
                    { name: 'Estimated workload', data: data.estimated },
                ],
                xaxis: { categories: data.forecastLabels, labels: { rotate: -35 } },
                stroke: { width: [3, 3], dashArray: [0, 6], curve: 'straight' },
                markers: { size: 5 },
                tooltip: { shared: true, intersect: false },
            });
        }
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize);
    else initialize();
})();
