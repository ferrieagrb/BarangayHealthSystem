<?php

namespace Tests\Feature;

use App\Http\Controllers\AdminPermissionController;
use App\Http\Controllers\AdminSettings;
use App\Http\Controllers\AdminUserManagementController;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\DashboardDiagnosisAnalytics;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminDashboardPermissionChangesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('username')->nullable();
            $table->string('password');
            $table->string('role');
            $table->boolean('must_change_password')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('user_permissions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('feature');
            $table->string('access');
            $table->timestamps();
        });
        Schema::create('supplies', function (Blueprint $table) {
            $table->id();
            $table->string('category');
            $table->integer('quantity');
            $table->softDeletes();
        });
        Schema::create('system_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key');
            $table->text('value');
            $table->timestamps();
        });
        $migration = require database_path('migrations/2026_09_22_195755_create_admin_activity_logs_table.php');
        $migration->up();

        $this->actingAs(User::create([
            'name' => 'Dashboard Admin', 'email' => 'admin@example.test',
            'password' => 'password', 'role' => 'admin',
        ]));
        SystemSetting::create(['key' => 'password_reentry_required', 'value' => 'false']);
    }

    private function recentLogs()
    {
        $analytics = $this->mock(DashboardDiagnosisAnalytics::class);
        $analytics->shouldReceive('build')->once()->andReturn([]);

        return app(AdminSettings::class)->dashboard($analytics)->getData()['recentLogs'];
    }

    private function createUser(): User
    {
        app(AdminUserManagementController::class)->store(Request::create('/admin/users', 'POST', [
            'name' => 'New BHW', 'email' => 'bhw@example.test', 'role' => 'bhw',
        ]));

        return User::where('email', 'bhw@example.test')->firstOrFail();
    }

    public function test_new_user_permission_changes_include_actor_target_and_access_details(): void
    {
        $user = $this->createUser();
        app(AdminPermissionController::class)->update(Request::create('/admin/permissions/'.$user->id, 'PUT', [
            'permissions' => ['patients' => 'write', 'reports' => 'read'],
        ]), $user);

        $logs = $this->recentLogs();
        $this->assertCount(2, $logs);
        $this->assertSame('permissions.updated', $logs[0]->action);
        $this->assertSame('Dashboard Admin', $logs[0]->admin_name);
        $this->assertSame('New BHW', $logs[0]->target_name);
        $this->assertSame('Patient Records: No Access → Read / Write; Reports & Analytics: No Access → Read Only', $logs[0]->changes);
        $this->assertSame(now()->format('Y-m-d'), $logs[0]->created_at->format('Y-m-d'));
        $this->assertSame('user.created', $logs[1]->action);
    }

    public function test_role_changes_are_recorded_but_profile_only_updates_are_excluded(): void
    {
        $user = $this->createUser();
        $controller = app(AdminUserManagementController::class);
        $controller->update(Request::create('/admin/users/'.$user->id, 'PUT', [
            'name' => $user->name, 'email' => $user->email, 'role' => 'citizen',
        ]), $user->id);
        $controller->update(Request::create('/admin/users/'.$user->id, 'PUT', [
            'name' => 'Renamed User', 'email' => $user->email, 'role' => 'citizen',
        ]), $user->id);

        $logs = $this->recentLogs();
        $this->assertCount(2, $logs);
        $this->assertSame('Changed role for New BHW from bhw to citizen.', $logs[0]->changes);
        $this->assertSame(['role' => 'bhw'], json_decode($logs[0]->old_values, true));
        $this->assertSame(['role' => 'citizen'], json_decode($logs[0]->new_values, true));
    }

    public function test_recent_changes_are_limited_and_keep_archived_user_names(): void
    {
        $user = $this->createUser();
        for ($i = 1; $i <= 12; $i++) {
            DB::table('admin_activity_logs')->insert([
                'admin_id' => auth()->id(), 'target_type' => User::class, 'target_id' => $user->id,
                'action' => 'permissions.updated', 'description' => 'Saved permissions',
                'old_values' => json_encode(['patients' => 'write']),
                'new_values' => json_encode(['patients' => 'none']),
                'created_at' => now()->addSeconds($i), 'updated_at' => now(),
            ]);
        }
        $user->delete();

        $logs = $this->recentLogs();
        $this->assertCount(10, $logs);
        $this->assertSame(DB::table('admin_activity_logs')->max('id'), $logs[0]->id);
        $this->assertSame('New BHW', $logs[0]->target_name);
        $this->assertSame('Patient Records: Read / Write → No Access', $logs[0]->changes);
    }

    public function test_dashboard_has_an_empty_collection_before_any_changes(): void
    {
        $this->assertCount(0, $this->recentLogs());
    }
}
