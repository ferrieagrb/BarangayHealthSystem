<?php

namespace App\Services;

use App\Models\HealthRecord;
use App\Models\User;
use App\Models\citizens;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardDiagnosisAnalytics
{
    public function __construct(
        private readonly BhwCitizenAccess $citizenAccess,
        private readonly DiagnosisRecordWorkloadForecaster $forecaster,
    ) {}

    public function build(User $user): array
    {
        $citizens = citizens::query();
        if ($user->role !== 'admin') {
            $this->citizenAccess->scopeCitizens($citizens, $user);
        }
        $base = HealthRecord::query()
            ->whereIn('citizen_id', $citizens->select('id'))
            ->whereNotNull('record_date')
            ->whereDate('record_date', '<=', today())
            ->whereNotNull('diagnosis')
            ->whereRaw("TRIM(diagnosis) <> ''");

        $rankings = (clone $base)
            ->whereDate('record_date', '>=', today()->subDays(29))
            ->selectRaw('MIN(TRIM(diagnosis)) AS diagnosis, COUNT(*) AS records, COUNT(DISTINCT citizen_id) AS citizens')
            ->groupByRaw('LOWER(TRIM(diagnosis))')
            ->havingRaw('COUNT(DISTINCT citizen_id) >= 3')
            ->orderByDesc('records')->orderBy('diagnosis')->limit(6)->get();

        $monthExpression = match (DB::connection()->getDriverName()) {
            'mysql', 'mariadb' => "DATE_FORMAT(record_date, '%Y-%m')",
            'pgsql' => "TO_CHAR(record_date, 'YYYY-MM')",
            'sqlite' => "strftime('%Y-%m', record_date)",
            default => throw new \RuntimeException('Unsupported database driver for diagnosis reporting.'),
        };
        $currentMonth = today()->startOfMonth();
        $firstDate = (clone $base)->min('record_date');
        $firstMonth = $firstDate ? Carbon::parse($firstDate)->startOfMonth() : $currentMonth->copy();
        $cursor = $firstMonth->max($currentMonth->copy()->subMonthsNoOverflow(12))->copy();
        $monthly = (clone $base)->whereDate('record_date', '>=', $cursor)
            ->selectRaw("$monthExpression AS month_key, COUNT(*) AS records, COUNT(DISTINCT citizen_id) AS citizens")
            ->groupByRaw($monthExpression)->get()->keyBy('month_key');
        $labels = $records = $citizenCounts = $history = [];
        $hasHiddenHistory = false;
        while ($cursor->lte($currentMonth)) {
            $row = $monthly->get($cursor->format('Y-m'));
            $hidden = $row && (int) $row->citizens < 3;
            $labels[] = $cursor->format('M Y') . ($cursor->equalTo($currentMonth) ? ' (partial)' : '');
            $records[] = $hidden ? null : (int) ($row?->records ?? 0);
            $citizenCounts[] = $hidden ? null : (int) ($row?->citizens ?? 0);
            if ($cursor->lt($currentMonth)) {
                $hasHiddenHistory = $hasHiddenHistory || $hidden;
                $history[] = (int) ($row?->records ?? 0);
            }
            $cursor->addMonthNoOverflow();
        }

        // Suppressed buckets must never become model inputs or be exposed by a forecast.
        $forecast = $this->forecaster->forecast($hasHiddenHistory ? [] : $history);
        if ($hasHiddenHistory) {
            $forecast['reason'] = 'The forecast is withheld because a completed month has fewer than three distinct citizens.';
        }
        $completedLabels = array_slice($labels, 0, -1);
        $completedRecords = array_slice($records, 0, -1);
        $forecastLabels = $completedLabels;
        $observed = $completedRecords;
        $estimated = array_fill(0, count($completedRecords), null);
        if ($forecast['available']) {
            foreach ($forecast['forecast_values'] as $offset => $value) {
                $forecastLabels[] = $currentMonth->copy()->addMonthsNoOverflow($offset)->format('M Y');
                $observed[] = null;
                $estimated[] = $value;
            }
        }

        return [
            'scope' => $user->role === 'admin' ? 'All registered citizens' : 'Citizens accessible to your account',
            'rankingLabels' => $rankings->pluck('diagnosis')->all(),
            'rankingRecords' => $rankings->pluck('records')->map(fn ($count) => (int) $count)->all(),
            'monthlyLabels' => $labels,
            'monthlyRecords' => $records,
            'monthlyCitizens' => $citizenCounts,
            'forecast' => $forecast,
            'forecastLabels' => $forecastLabels,
            'observed' => $observed,
            'estimated' => $estimated,
        ];
    }
}
