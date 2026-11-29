document.addEventListener('DOMContentLoaded', () => {
    const charts = new Map();
    const refresh = document.getElementById('refreshDashboard');
    let sessionsLoading = false;
    let chartsLoading = false;
    const number = value => Number(value) || 0;

    function message(element, text) {
        const paragraph = document.createElement('p');
        paragraph.className = 'sa-message';
        paragraph.textContent = text;
        element.replaceChildren(paragraph);
    }

    async function chart(id, url, type) {
        const element = document.getElementById(id);
        if (!element) return;
        try {
            const data = await window.BheamsAdmin.request(url);
            if (!Array.isArray(data)) throw new Error('Unexpected analytics response.');
            charts.get(id)?.destroy();
            charts.delete(id);
            if (!data.length) { message(element, 'No recorded activity for this period.'); return; }
            if (typeof window.ApexCharts !== 'function') throw new Error('Charts could not load. Check your connection and refresh.');
            element.replaceChildren();
            const textColor = getComputedStyle(document.body).getPropertyValue('--theme-muted').trim() || '#64748b';
            const options = {
                chart: { type, height: 260, width: '100%', fontFamily: 'Poppins, sans-serif', foreColor: textColor, toolbar: { show: false }, animations: { enabled: false } },
                theme: { mode: document.documentElement.dataset.theme === 'dark' ? 'dark' : 'light' },
                series: type === 'area'
                    ? [{ name: 'Registered users', data: data.map(item => number(item.count)) }]
                    : [{ name: 'Page views', data: data.map(item => number(item.views)) }, { name: 'Average load time (ms)', data: data.map(item => item.avg_load_time == null ? null : number(item.avg_load_time)) }],
                colors: ['#3269b5', '#43a897'],
                stroke: { curve: 'smooth', width: 2 },
                dataLabels: { enabled: false },
                grid: { borderColor: getComputedStyle(document.body).getPropertyValue('--theme-border').trim() || '#e2e8f0', padding: { left: 4, right: 8 } },
                xaxis: { categories: data.map(item => item.date), labels: { style: { fontSize: '10px' } } },
                yaxis: type === 'area' ? { min: 0, forceNiceScale: true, decimalsInFloat: 0 } : [{ min: 0, decimalsInFloat: 0, title: { text: 'Views' } }, { opposite: true, min: 0, title: { text: 'Milliseconds' } }],
                legend: { position: 'top', fontSize: '11px' },
                fill: { opacity: type === 'area' ? .12 : 1 },
                plotOptions: { bar: { borderRadius: 3, columnWidth: '45%' } }
            };
            const instance = new window.ApexCharts(element, options);
            charts.set(id, instance);
            await instance.render();
        } catch (error) { message(element, error.message); }
    }

    async function updateActiveSessions() {
        if (sessionsLoading) return;
        sessionsLoading = true;
        const status = document.getElementById('sessionsStatus');
        try {
            const data = await window.BheamsAdmin.request('/superadmin/active-sessions-json');
            const badge = document.getElementById('active-session-count-badge');
            if (badge) badge.textContent = `${number(data.count)} Online Now`;
            const onlineCount = document.getElementById('onlineUserCount');
            if (onlineCount) onlineCount.textContent = new Intl.NumberFormat().format(number(data.count));
            const tbody = document.getElementById('active-sessions-table-body');
            if (!tbody) return;
            tbody.replaceChildren();
            for (const session of Array.isArray(data.sessions) ? data.sessions : []) {
                const row = document.createElement('tr');
                const user = document.createElement('td');
                for (const [className, text] of [['table-user-name', session.name ?? 'Unknown user'], ['table-user-email', session.email ?? '']]) {
                    const div = document.createElement('div'); div.className = className; div.textContent = text; user.appendChild(div);
                }
                row.appendChild(user);
                for (const text of [session.location ?? 'Location unavailable', session.time_ago ?? 'Recently active']) {
                    const cell = document.createElement('td'); cell.className = 'table-subtext'; cell.textContent = text; row.appendChild(cell);
                }
                tbody.appendChild(row);
            }
            if (!tbody.children.length) {
                const row = document.createElement('tr'); const cell = document.createElement('td');
                cell.colSpan = 3; cell.className = 'empty-table'; cell.textContent = 'No active sessions in the last 15 minutes.'; row.appendChild(cell); tbody.appendChild(row);
            }
            if (status) status.textContent = 'Active in the last 15 minutes. Last updated ' + new Date().toLocaleTimeString() + '.';
        } catch (error) { if (status) status.textContent = error.message + ' Previously loaded sessions may be out of date.'; }
        finally { sessionsLoading = false; }
    }

    async function refreshDashboard() {
        if (chartsLoading) return;
        chartsLoading = true;
        if (refresh) { refresh.disabled = true; refresh.textContent = 'Refreshing...'; }
        try {
            await Promise.allSettled([
                chart('userAnalyticsApexChart', '/superadmin/user-analytics', 'area'),
                chart('websitePerformanceChart', '/superadmin/website-performance', 'bar'),
                updateActiveSessions()
            ]);
        } finally {
            chartsLoading = false;
            if (refresh) { refresh.disabled = false; refresh.textContent = 'Refresh dashboard'; }
        }
    }
    refresh?.addEventListener('click', refreshDashboard);
    refreshDashboard();
    window.setInterval(() => { if (!document.hidden) updateActiveSessions(); }, 10000);
    document.addEventListener('bheams:appearance', event => {
        const dark = event.detail.theme === 'dark';
        for (const instance of charts.values()) instance.updateOptions({ theme: { mode: dark ? 'dark' : 'light' }, chart: { foreColor: dark ? '#b0bfd2' : '#64748b' } });
    });
});
