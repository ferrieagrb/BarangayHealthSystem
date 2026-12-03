<?php

namespace App\Http\Controllers;

use App\Models\citizens;
use App\Models\HealthRecord;
use App\Models\Event;
use App\Models\Supply;
use App\Models\Referral;
use App\Models\Announcement;
use App\Models\Purok;
use App\Models\PurokSubgroup;
use Illuminate\Support\Facades\DB;

class BhwHomeController extends Controller
{
    public function index(\App\Services\DashboardDiagnosisAnalytics $diagnosisAnalytics)
    {
        $dashboardDiagnosis = $diagnosisAnalytics->build(auth()->user());
        // Total citizens
        $totalCitizens = citizens::count();

        // Most common disease
        $popularDisease = HealthRecord::select('diagnosis', DB::raw('COUNT(*) as total'))
            ->groupBy('diagnosis')
            ->orderByDesc('total')
            ->first();
        $popularDisease = $popularDisease ? $popularDisease->diagnosis : 'N/A';

        // Upcoming events (next 5)
        $upcomingEvents = Event::whereDate('start', '>=', now())
            ->orderBy('start', 'asc')
            ->take(5)
            ->get();
        $upcomingEventsCount = $upcomingEvents->count();

        // Recent announcements (latest 5)
        $recentAnnouncements = Announcement::latest()
            ->take(5)
            ->get();

        // Inventory watch list for the dashboard panel
        $lowStockSupplies = Supply::whereColumn('quantity', '<=', 'min_stock')
            ->orderBy('quantity', 'asc')
            ->take(5)
            ->get();
        $totalInventory = Supply::count();
        $totalInventoryUnits = Supply::sum('quantity');

        // Recent referrals (latest 5)
        $recentReferrals = Referral::with('user')->latest()->take(5)->get();
        $totalReferrals = Referral::count();

        $latestPeriodStart = now()->subDays(13)->startOfDay();
        $previousPeriodStart = now()->subDays(27)->startOfDay();
        $previousPeriodEnd = now()->subDays(14)->endOfDay();
        $rate = function (int|float $current, int|float $previous): array {
            if ($previous == 0) {
                return [
                    'value' => $current > 0 ? '+100%' : 'No change',
                    'state' => $current > 0 ? 'up' : 'flat',
                    'icon' => $current > 0 ? '▲' : '•',
                ];
            }

            $change = round((($current - $previous) / $previous) * 100, 1);

            return [
                'value' => $change > 0 ? '+' . abs($change) . '%' : ($change < 0 ? '-' . abs($change) . '%' : 'No change'),
                'state' => $change > 0 ? 'up' : ($change < 0 ? 'down' : 'flat'),
                'icon' => $change > 0 ? '▲' : ($change < 0 ? '▼' : '•'),
            ];
        };

        $dashboardTrends = [
            'citizens' => $rate(
                citizens::whereBetween('created_at', [$latestPeriodStart, now()])->count(),
                citizens::whereBetween('created_at', [$previousPeriodStart, $previousPeriodEnd])->count()
            ),
            'inventory' => $rate(
                Supply::whereBetween('created_at', [$latestPeriodStart, now()])->sum('quantity'),
                Supply::whereBetween('created_at', [$previousPeriodStart, $previousPeriodEnd])->sum('quantity')
            ),
            'referrals' => $rate(
                Referral::whereBetween('created_at', [$latestPeriodStart, now()])->count(),
                Referral::whereBetween('created_at', [$previousPeriodStart, $previousPeriodEnd])->count()
            ),
            'diagnoses' => $rate(
                HealthRecord::whereBetween('created_at', [$latestPeriodStart, now()])->count(),
                HealthRecord::whereBetween('created_at', [$previousPeriodStart, $previousPeriodEnd])->count()
            ),
        ];

        // Heatmap: diagnoses recorded in the last 7 days, grouped by the
        // citizen's subgroup (falling back to their family's subgroup / Purok).
        $recentRecords = HealthRecord::with('citizen.family')
            ->where('created_at', '>=', now()->subDays(7)->startOfDay())
            ->get();
        $subgroupCounts = [];
        $purokCounts = [];
        $subgroupDiagnoses = [];
        $purokDiagnoses = [];
        $purokIdByName = Purok::pluck('id', 'name');
        $subgroupPurokIds = PurokSubgroup::pluck('purok_id', 'id');

        foreach ($recentRecords as $record) {
            $citizen = $record->citizen;
            if (!$citizen) {
                continue;
            }

            $subgroupId = $citizen->subgroup_id ?? $citizen->family?->subgroup_id;
            $diagnosis = mb_strtolower(trim($record->diagnosis ?? '')) ?: 'unspecified';
            $purokId = $subgroupId
                ? ($subgroupPurokIds[$subgroupId] ?? null)
                : ($citizen->family?->purok_id ?? $purokIdByName[$citizen->Citizen_Purok] ?? null);

            if ($subgroupId) {
                $subgroupCounts[$subgroupId] = ($subgroupCounts[$subgroupId] ?? 0) + 1;
                $subgroupDiagnoses[$subgroupId][$diagnosis] = ($subgroupDiagnoses[$subgroupId][$diagnosis] ?? 0) + 1;
            }
            if ($purokId) {
                $purokCounts[$purokId] = ($purokCounts[$purokId] ?? 0) + 1;
                $purokDiagnoses[$purokId][$diagnosis] = ($purokDiagnoses[$purokId][$diagnosis] ?? 0) + 1;
            }
        }

        $mappedSubgroups = PurokSubgroup::with('purok')->get()->filter(
            fn ($subgroup) => $subgroup->boundary || ($subgroup->latitude !== null && $subgroup->longitude !== null)
        );
        $subgroupTotalsByPurok = [];
        foreach ($mappedSubgroups as $subgroup) {
            $pid = $subgroup->purok_id;
            $subgroupTotalsByPurok[$pid] = ($subgroupTotalsByPurok[$pid] ?? 0) + ($subgroupCounts[$subgroup->id] ?? 0);
            foreach ($subgroupDiagnoses[$subgroup->id] ?? [] as $diagnosis => $count) {
                $purokDiagnoses[$pid][$diagnosis] = max(0, ($purokDiagnoses[$pid][$diagnosis] ?? 0) - $count);
            }
        }
        $diagnosisList = fn (array $counts) => collect($counts)
            ->filter(fn ($count) => $count > 0)
            ->map(fn ($count, $diagnosis) => ['diagnosis' => ucfirst($diagnosis), 'count' => $count])
            ->values()->all();

        $purokHeatmapData = Purok::all()->map(fn ($purok) => [
            'type' => 'purok',
            'label' => $purok->name,
            'lat' => $purok->latitude,
            'lng' => $purok->longitude,
            'boundary' => $purok->boundary,
            'count' => (int) ($purokCounts[$purok->id] ?? 0),
            'diagnoses' => $diagnosisList($purokDiagnoses[$purok->id] ?? []),
            // Only subtract mapped subgroups. Others contribute at the Purok's location.
            'weight' => max(0, (int) ($purokCounts[$purok->id] ?? 0) - (int) ($subgroupTotalsByPurok[$purok->id] ?? 0)),
        ])->concat(
            $mappedSubgroups->map(fn ($subgroup) => [
                'type' => 'subgroup',
                'label' => trim(($subgroup->purok->name ?? '') . ' / ' . $subgroup->name, ' /'),
                'lat' => $subgroup->latitude,
                'lng' => $subgroup->longitude,
                'boundary' => $subgroup->boundary,
                'dot_boundary' => $subgroup->boundary ?: $subgroup->purok?->boundary,
                'count' => (int) ($subgroupCounts[$subgroup->id] ?? 0),
                'diagnoses' => $diagnosisList($subgroupDiagnoses[$subgroup->id] ?? []),
                'weight' => (int) ($subgroupCounts[$subgroup->id] ?? 0),
            ])
        )->filter(fn ($area) => $area['boundary'] || ($area['lat'] !== null && $area['lng'] !== null))
            ->values();

        return view('bhw.home', compact(
            'totalCitizens',
            'popularDisease',
            'upcomingEvents',
            'upcomingEventsCount',
            'recentAnnouncements',
            'lowStockSupplies',
            'totalInventory',
            'recentReferrals',
            'totalReferrals'
            , 'totalInventoryUnits'
            , 'dashboardTrends'
            , 'purokHeatmapData'
            , 'dashboardDiagnosis'
        ));
    }
}
