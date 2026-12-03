<section class="dashboard-diagnosis" aria-labelledby="dashboardDiagnosisHeading">
    <div class="dashboard-diagnosis-heading">
        <h2 id="dashboardDiagnosisHeading">Diagnosis insights &amp; predictive analysis</h2>
        <p>{{ $dashboardDiagnosis['scope'] }} · Based on recorded diagnosis dates. Counts are records, not confirmed new cases. Groups with fewer than three distinct citizens are hidden.</p>
    </div>
    <div class="dashboard-diagnosis-grid">
        <article class="dashboard-diagnosis-card">
            <h3>Most recorded diagnoses</h3>
            <p>Top six diagnoses in the last 30 days.</p>
            @if(count($dashboardDiagnosis['rankingLabels']))
                <div id="dashboardDiagnosisRanking" class="dashboard-diagnosis-chart" role="img" aria-label="Top diagnosis record counts in the last 30 days"></div>
                <details><summary>View diagnosis counts</summary>
                    <table><thead><tr><th>Diagnosis</th><th>Records</th></tr></thead><tbody>
                        @foreach($dashboardDiagnosis['rankingLabels'] as $index => $label)
                            <tr><td>{{ $label }}</td><td>{{ $dashboardDiagnosis['rankingRecords'][$index] }}</td></tr>
                        @endforeach
                    </tbody></table>
                </details>
            @else
                <div class="dashboard-diagnosis-empty">No diagnoses meet the minimum of three distinct citizens in the last 30 days.</div>
            @endif
        </article>
        <article class="dashboard-diagnosis-card">
            <h3>Monthly diagnosis activity</h3>
            <p>Records and distinct citizens over the latest 12 completed months and the current partial month. Gaps indicate hidden totals.</p>
            <div id="dashboardDiagnosisMonthly" class="dashboard-diagnosis-chart" role="img" aria-label="Monthly diagnosis records and distinct citizens"></div>
            <details><summary>View monthly counts</summary>
                <table><thead><tr><th>Month</th><th>Records</th><th>Citizens</th></tr></thead><tbody>
                    @foreach($dashboardDiagnosis['monthlyLabels'] as $index => $label)
                        <tr><td>{{ $label }}</td><td>{{ $dashboardDiagnosis['monthlyRecords'][$index] ?? 'Hidden' }}</td><td>{{ $dashboardDiagnosis['monthlyCitizens'][$index] ?? 'Hidden' }}</td></tr>
                    @endforeach
                </tbody></table>
            </details>
        </article>
        <article class="dashboard-diagnosis-card dashboard-diagnosis-wide">
            <div class="dashboard-diagnosis-title">
                <h3>Diagnosis workload forecast</h3>
                <span class="dashboard-diagnosis-status">{{ $dashboardDiagnosis['forecast']['available'] ? 'Baseline estimate' : 'Waiting for sufficient history' }}</span>
            </div>
            <p>Completed-month records compared with estimates for the current month and the following two months. The partial current month is excluded from model fitting.</p>
            @if($dashboardDiagnosis['forecast']['available'])
                <div class="dashboard-diagnosis-metrics">
                    @foreach($dashboardDiagnosis['forecast']['forecast_values'] as $index => $value)
                        <div><span>{{ array_slice($dashboardDiagnosis['forecastLabels'], -3)[$index] }} estimate</span><strong>{{ number_format($value, 1) }}</strong><small>diagnosis records</small></div>
                    @endforeach
                </div>
                <div id="dashboardDiagnosisForecast" class="dashboard-diagnosis-chart" role="img" aria-label="Observed diagnosis workload and three monthly estimates"></div>
                <details><summary>View observed and estimated workload</summary>
                    <table><thead><tr><th>Month</th><th>Recorded</th><th>Estimated</th></tr></thead><tbody>
                        @foreach($dashboardDiagnosis['forecastLabels'] as $index => $label)
                            <tr><td>{{ $label }}</td><td>{{ $dashboardDiagnosis['observed'][$index] ?? '—' }}</td><td>{{ $dashboardDiagnosis['estimated'][$index] ?? '—' }}</td></tr>
                        @endforeach
                    </tbody></table>
                </details>
                <p>Method: {{ $dashboardDiagnosis['forecast']['method'] }}. Backtest mean absolute error: {{ number_format($dashboardDiagnosis['forecast']['mae'], 2) }} records. Selected against a last-month baseline using three monthly backtests.</p>
                <p>This estimate supports workload planning. It has no formal prediction interval and does not establish an outbreak or predict an individual's illness.</p>
            @else
                <div class="dashboard-diagnosis-empty">{{ $dashboardDiagnosis['forecast']['reason'] }}</div>
            @endif
        </article>
    </div>
</section>
<script nonce="{{ request()->attributes->get('csp_nonce') }}" id="dashboardDiagnosisData" type="application/json">@json($dashboardDiagnosis)</script>
<script nonce="{{ request()->attributes->get('csp_nonce') }}" src="{{ asset('js/dashboard-diagnosis.js') }}?v={{ filemtime(public_path('js/dashboard-diagnosis.js')) }}" defer></script>
