<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SystemAnalyticsController extends Controller
{
    public function index()
    {
        // 2. Hostinger Disk Usage
        $configuredLimit = config('monitoring.storage_limit_gb');
        $hostingerPlanLimitGb = is_numeric($configuredLimit) && $configuredLimit > 0 ? (float) $configuredLimit : null;
        $totalBytesLimit = $hostingerPlanLimitGb ? $hostingerPlanLimitGb * 1024 * 1024 * 1024 : null;

        $usedBytes = 0;
        $storagePath = storage_path('app');
        if (is_dir($storagePath)) {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($storagePath, \RecursiveDirectoryIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if ($file->isFile()) {
                    $usedBytes += $file->getSize();
                }
            }
        }

        // Database Size
        $databaseSizeMb = null;
        try {
            if (DB::getDriverName() === 'mysql') {
                $dbSizeResult = DB::select('SELECT ROUND(SUM(data_length + index_length) / 1024 / 1024, 2) AS size_mb FROM information_schema.TABLES WHERE table_schema = DATABASE()');
                $databaseSizeMb = $dbSizeResult[0]->size_mb ?? null;
            } elseif (DB::getDriverName() === 'sqlite') {
                $databaseSizeMb = round(DB::select('PRAGMA page_count')[0]->page_count * DB::select('PRAGMA page_size')[0]->page_size / 1024 / 1024, 2);
            }
        } catch (\Exception $e) {
            $databaseSizeMb = null;
        }

        $totalUsedBytes = $usedBytes + ($databaseSizeMb * 1024 * 1024);
        $diskUsagePercent = $totalBytesLimit ? min(100, round(($totalUsedBytes / $totalBytesLimit) * 100, 2)) : null;

        $usedFormatted = $totalUsedBytes >= 1073741824
            ? round($totalUsedBytes / 1024 / 1024 / 1024, 2).' GB'
            : round($totalUsedBytes / 1024 / 1024, 2).' MB';

        // 3. Failed Jobs Count
        $failedJobsCount = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;

        // 4. Browser Demographics
        $browsers = [];
        if (Schema::hasTable('page_views') && Schema::hasColumn('page_views', 'browser')) {
            $browsers = DB::table('page_views')
                ->select('browser', DB::raw('count(*) as total'))
                ->groupBy('browser')
                ->get();
        }

        // 5. Core Record Counts
        $totalUsers = Schema::hasTable('users') ? DB::table('users')->whereNull('deleted_at')->count() : 0;
        $totalPageViews = Schema::hasTable('page_views') ? DB::table('page_views')->count() : 0;

        // Active sessions in the last 15 minutes
        $activeSessions = 0;
        if (Schema::hasTable('sessions') && Schema::hasTable('users')) {
            $fifteenMinsAgo = Carbon::now()->subMinutes(15)->timestamp;
            $activeSessions = DB::table('sessions')->join('users', 'sessions.user_id', '=', 'users.id')
                ->whereNull('users.deleted_at')->where('last_activity', '>=', $fifteenMinsAgo)
                ->distinct()->count('sessions.user_id');
        }

        // 6. Top 5 Visited Pages
        $topPages = [];
        if (Schema::hasTable('page_views')) {
            $topPages = DB::table('page_views')
                ->select('url', DB::raw('count(*) as total_views'))
                ->groupBy('url')
                ->orderByDesc('total_views')
                ->limit(5)
                ->get();
        }

        $auditLogs = [];
        if (Schema::hasTable('admin_activity_logs')) {
            $auditLogs = DB::table('admin_activity_logs')
                ->join('users', 'admin_activity_logs.admin_id', '=', 'users.id')
                ->select('admin_activity_logs.*', 'users.name as admin_name', 'users.email as admin_email')
                ->orderByDesc('admin_activity_logs.created_at')
                ->limit(10)
                ->get();
        }

        return response()->json([
            'server' => [
                'disk_usage_percent' => $diskUsagePercent,
                'disk_used_text' => $usedFormatted,
                'disk_total_text' => $hostingerPlanLimitGb ? $hostingerPlanLimitGb.' GB' : null,
                'db_size_mb' => $databaseSizeMb,
            ],
            'records' => [
                'total_users' => $totalUsers,
                'active_sessions' => $activeSessions,
                'total_page_views' => $totalPageViews,
            ],
            'top_pages' => $topPages,
            'errors' => [
                'failed_jobs' => $failedJobsCount,
            ],
            'demographics' => $browsers,
            'audit_logs' => $auditLogs,
        ]);
    }
}
