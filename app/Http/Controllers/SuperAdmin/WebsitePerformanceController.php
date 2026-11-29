<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class WebsitePerformanceController extends Controller
{
    public function getPerformanceData()
    {
        // Missing telemetry is an empty state, never fabricated traffic.
        if (! DB::getSchemaBuilder()->hasTable('page_views')) {
            return response()->json([]);
        }

        $startDate = Carbon::now()->subDays(30)->startOfDay();

        // Fetch daily views and average load time from the database
        $data = DB::table('page_views')
            ->select(
                DB::raw('DATE(created_at) as date'),
                DB::raw('count(*) as views'),
                DB::raw(DB::getSchemaBuilder()->hasColumn('page_views', 'load_time') ? 'ROUND(AVG(load_time)) as avg_load_time' : 'NULL as avg_load_time')
            )
            ->where('created_at', '>=', $startDate)
            ->groupBy('date')
            ->orderBy('date', 'asc')
            ->get();

        return response()->json($data);
    }
}
