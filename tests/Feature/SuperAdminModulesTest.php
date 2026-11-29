<?php

namespace Tests\Feature;

use App\Http\Middleware\SystemMaintenance;
use App\Http\Middleware\TrackPageViews;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SuperAdminModulesTest extends TestCase
{
    protected User $actor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([SystemMaintenance::class, TrackPageViews::class]);
        Cache::flush();
        Http::preventStrayRequests();
        config(['mail.default' => 'array', 'filesystems.disks.sftp.host' => null]);
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            foreach (['name', 'email', 'username', 'password', 'role', 'theme', 'font_size'] as $field) {
                $table->string($field)->nullable();
            }
            $table->unsignedBigInteger('citizen_id')->nullable();
            $table->boolean('must_change_password')->default(false);
            $table->boolean('is_locked')->default(false);
            $table->unsignedInteger('failed_login_attempts')->default(0);
            $table->timestamp('locked_until')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->integer('last_activity');
        });
        Schema::create('system_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });
        Schema::create('user_permissions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('feature');
            $table->string('access');
        });
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action');
            $table->text('description');
            $table->string('ip_address')->nullable();
            $table->timestamps();
        });
        Schema::create('admin_activity_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_id')->nullable();
            $table->string('action');
            foreach (['scope', 'target_type', 'target_id', 'old_values', 'new_values', 'description', 'ip_address'] as $field) {
                $table->text($field)->nullable();
            }
            $table->timestamps();
        });
        $this->actor = $this->makeUser('superadmin');
        $this->actingAs($this->actor);
    }

    private function makeUser(string $role = 'bhw'): User
    {
        return User::create(['name' => ucfirst($role).' Module Tester', 'email' => $role.User::withTrashed()->count().'@example.test', 'username' => $role.User::withTrashed()->count(), 'password' => 'Password123!', 'role' => $role, 'theme' => 'light', 'font_size' => 'normal']);
    }

    private function addSession(string $id, ?int $userId, int $minutes = 0): void
    {
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $userId, 'ip_address' => '127.0.0.1', 'last_activity' => now()->subMinutes($minutes)->timestamp]);
    }

    public function test_all_modules_render_and_non_superadmins_cannot_access_them(): void
    {
        $this->makeUser();
        $routes = ['dashboard', 'users', 'users.create', 'system.analytics.page', 'system.connections.page', 'audit-logs', 'system.settings'];
        foreach ($routes as $route) {
            $response = $this->get(route('superadmin.'.$route))->assertOk()->assertSee('css/superadmin/shared-ui.css')->assertSee('Administration workspace');
            if ($directory = getenv('BHEAMS_SUPERADMIN_FIXTURES')) {
                if (! is_dir($directory)) {
                    mkdir($directory, 0777, true);
                }
                file_put_contents($directory.'/'.$route.'.html', $response->getContent());
            }
        }
        foreach (['admin', 'bhw', 'citizen'] as $role) {
            $this->actingAs($this->makeUser($role));
            foreach ($routes as $route) {
                $this->getJson(route('superadmin.'.$route))->assertForbidden();
            }
        }
    }

    public function test_dashboard_uses_recent_authenticated_sessions_and_real_security_counts(): void
    {
        $other = $this->makeUser();
        $archived = $this->makeUser();
        $archived->delete();
        $this->addSession('first', $this->actor->id);
        $this->addSession('second-device', $this->actor->id);
        $this->addSession('stale', $other->id, 30);
        $this->addSession('guest', null);
        $this->addSession('archived', $archived->id);
        $other->update(['is_locked' => true]);
        DB::table('audit_logs')->insert([
            ['action' => 'login.failed', 'description' => 'Recent failed login', 'created_at' => now()],
            ['action' => 'login.failed', 'description' => 'Older failed login', 'created_at' => now()->subDays(2)],
        ]);
        $this->get(route('superadmin.dashboard'))->assertOk()->assertViewHas('activeUserCount', 1)->assertViewHas('failedLoginCount', 1)->assertViewHas('lockedAccountCount', 1)->assertViewHas('totalUsers', 2)->assertDontSee('Clear Failed Login Cache');
        $this->getJson(route('superadmin.sessions.json'))->assertOk()->assertJsonPath('count', 1)->assertJsonCount(2, 'sessions')->assertJsonStructure(['sessions' => [['time_ago', 'location']]]);
        $this->getJson('/superadmin/system-analytics-data')->assertOk()->assertJsonPath('records.active_sessions', 1)->assertJsonPath('records.total_users', 2)->assertJsonPath('server.disk_total_text', null)->assertJsonPath('server.disk_usage_percent', null);
        Http::assertNothingSent();
    }

    public function test_missing_traffic_is_empty_and_missing_load_time_is_not_fabricated(): void
    {
        $this->getJson('/superadmin/website-performance')->assertOk()->assertExactJson([]);
        Schema::create('page_views', function (Blueprint $table) {
            $table->id();
            $table->string('url');
            $table->timestamps();
        });
        DB::table('page_views')->insert(['url' => '/dashboard', 'created_at' => now()]);
        $this->getJson('/superadmin/website-performance')->assertOk()->assertJsonPath('0.views', 1)->assertJsonPath('0.avg_load_time', null);
    }

    public function test_connections_status_and_backup_password_gate_are_available(): void
    {
        $this->getJson(route('superadmin.system.connections.status'))->assertOk()
            ->assertJsonStructure(['checked_at', 'connections' => [['name', 'status', 'state', 'detail']]]);
        $this->get(route('superadmin.system.settings.backup'))->assertRedirect(route('password.confirm'));
        Http::assertNothingSent();
    }

    public function test_create_user_page_posts_to_the_correct_role_route_and_creates_the_account(): void
    {
        $this->get(route('superadmin.users.create'))->assertOk()->assertSee(route('superadmin.users.store'), false)->assertDontSee('value="staff"', false);
        $this->post(route('superadmin.users.store'), ['name' => 'New Operator', 'email' => 'operator@example.test', 'username' => 'operator', 'role' => 'bhw'])->assertRedirect(route('superadmin.users'));
        $this->assertDatabaseHas('users', ['email' => 'operator@example.test', 'role' => 'bhw', 'must_change_password' => true]);
    }

    public function test_audit_filters_include_archived_users_and_pdf_exports_and_validate_dates(): void
    {
        foreach (['user.archived', 'citizens.exported_pdf'] as $action) {
            DB::table('admin_activity_logs')->insert(['admin_id' => $this->actor->id, 'action' => $action, 'description' => $action.' test', 'created_at' => now()]);
        }
        $this->get(route('superadmin.audit-logs', ['category' => 'user_management']))->assertOk()->assertSee('user.archived')->assertDontSee('citizens.exported_pdf test');
        $this->get(route('superadmin.audit-logs', ['category' => 'import_export_events']))->assertOk()->assertSee('citizens.exported_pdf')->assertDontSee('user.archived test');
        $this->getJson(route('superadmin.audit-logs', ['date_from' => '2026-11-29', 'date_to' => '2026-01-01']))->assertUnprocessable()->assertJsonValidationErrors('date_to');
    }

    public function test_user_search_archive_and_reactivation_work(): void
    {
        $user = $this->makeUser();
        $this->get(route('superadmin.users', ['search' => $user->email, 'role' => 'bhw']))->assertOk()->assertViewHas('users', fn ($users) => $users->total() === 1);
        $this->delete(route('superadmin.users.delete', $user->id))->assertRedirect();
        $this->assertSoftDeleted('users', ['id' => $user->id]);
        $this->get(route('superadmin.users', ['archived' => 1]))->assertOk()->assertSee($user->email);
        $this->patch(route('superadmin.users.restore', $user->id))->assertRedirect();
        $this->assertFalse($user->fresh()->trashed());
        $this->assertTrue((bool) $user->fresh()->must_change_password);
    }

    public function test_system_settings_save_toggles_and_keep_old_inputs_after_validation_failure(): void
    {
        $this->put(route('superadmin.system.settings.update'), ['backup_frequency' => 'weekly', 'backup_destination' => 'local', 'max_failed_login_attempts' => 5, 'allow_dark_mode' => 1, 'vaccination_scheduling_enabled' => 1])->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('system_settings', ['key' => 'maintenance_mode', 'value' => '0']);
        $this->assertDatabaseHas('system_settings', ['key' => 'backup_frequency', 'value' => 'weekly']);
        $this->from(route('superadmin.system.settings'))->put(route('superadmin.system.settings.update'), ['backup_frequency' => 'daily', 'backup_destination' => 'local', 'max_failed_login_attempts' => 100])->assertSessionHasErrors('max_failed_login_attempts');
        $this->get(route('superadmin.system.settings'))->assertOk()->assertSee('Please check your settings.');
        $this->assertDatabaseHas('system_settings', ['key' => 'max_failed_login_attempts', 'value' => '5']);
    }
}
