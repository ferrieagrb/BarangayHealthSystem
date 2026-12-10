    (() => {
        const reportType = document.getElementById('reportType');
        const filterFields = document.querySelectorAll('.report-field[data-reports]');
        const graphicsToggles = document.querySelectorAll('.report-graphics-toggle');
        const updateReportFields = () => {
            filterFields.forEach((field) => {
                const isRelevant = field.dataset.reports.split(',').includes(reportType.value);
                field.hidden = !isRelevant;
                field.querySelectorAll('input, select').forEach((input) => {
                    input.disabled = !isRelevant;
                });
            });
            graphicsToggles.forEach((toggle) => {
                const relevant = toggle.dataset.reports.split(',').includes(reportType.value);
                toggle.hidden = !relevant;
                toggle.querySelector('input').disabled = !relevant;
            });
        };

        reportType.addEventListener('change', () => {
            updateReportFields();
            document.querySelectorAll('.report-field[data-reports][hidden] input, .report-field[data-reports][hidden] select')
                .forEach((input) => {
                    if (input.type === 'checkbox') input.checked = false;
                    else input.value = '';
                });
            document.querySelectorAll('input[name="search"]').forEach((input) => {
                input.value = '';
            });
        });
        updateReportFields();
    })();
