<?php

namespace Tests\Feature;

use App\Http\Middleware\SystemMaintenance;
use App\Http\Middleware\TrackPageViews;
use App\Models\User;
use App\Notifications\LoginConfirmation;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Route;
use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

class AppearancePreferencesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([SystemMaintenance::class, TrackPageViews::class]);
        Notification::fake();
        Cache::flush();
        foreach (['login_challenges', 'user_permissions', 'system_settings', 'audit_logs', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('username')->nullable();
            $table->string('password');
            $table->string('role');
            $table->string('theme')->nullable();
            $table->string('font_size')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->boolean('must_change_password')->default(false);
            $table->boolean('is_locked')->default(false);
            $table->timestamp('locked_until')->nullable();
            $table->integer('failed_login_attempts')->default(0);
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('user_permissions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('feature');
            $table->string('access');
        });
        Schema::create('system_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action');
            $table->text('description');
            $table->string('ip_address')->nullable();
            $table->timestamps();
        });
        (require database_path('migrations/2026_11_28_000001_create_login_challenges_table.php'))->up();
    }

    public function test_every_role_can_preview_without_persisting_and_save_only_its_own_preferences(): void
    {
        DB::table('system_settings')->insert(['key' => 'allow_dark_mode', 'value' => '1']);
        $other = $this->makeUser('citizen');
        foreach (['bhw', 'admin', 'superadmin', 'citizen'] as $role) {
            $user = $this->makeUser($role);
            foreach ($this->settingsUrls($role) as $url) {
                $response = $this->actingAs($user)->get($url)->assertOk()
                    ->assertSee('css/theme.css', false)
                    ->assertSee('js/appearance.js', false)
                    ->assertSee('css/sidebar-scroll.css', false)
                    ->assertSee('role="navigation"', false)
                    ->assertSee('tabindex="0"', false)
                    ->assertSee('data-theme="light"', false);

                if (in_array($url, [route('settings'), route('citizen.settings')], true)) {
                    $response->assertSee('data-appearance-form', false)
                        ->assertSee('Browser Notifications')
                        ->assertSee('My Devices')
                        ->assertSee('manifest.webmanifest');
                }
            }
            $this->assertSame('light', $user->fresh()->theme);
            $this->actingAs($user)->put(route('user.preferences.update'), [
                'theme' => 'dark', 'font_size' => 'xl', 'user_id' => $other->id,
            ])->assertRedirect()->assertSessionHasNoErrors();
            $this->assertSame('dark', $user->fresh()->theme);
            $this->assertSame('xl', $user->fresh()->font_size);
            $this->assertSame('light', $other->fresh()->theme);
            $this->assertSame('normal', $other->fresh()->font_size);
            $this->assertDatabaseHas('system_settings', ['key' => 'allow_dark_mode', 'value' => '1']);

            foreach ($this->settingsUrls($role) as $index => $url) {
                $response = $this->actingAs($user->fresh())->get($url)->assertOk()
                    ->assertSee('data-theme="dark"', false)->assertSee('data-font="xl"', false);
                // Optional real Blade output for the isolated browser checks; no production data.
                if ($directory = getenv('BHEAMS_APPEARANCE_FIXTURES')) {
                    if (!is_dir($directory)) {
                        mkdir($directory, 0777, true);
                    }
                    file_put_contents($directory . '/' . $role . '-' . $index . '.html', $response->getContent());
                }
            }
            $this->post(route('logout'))->assertRedirect();
            Auth::forgetGuards();
            $this->post(route('login.submit'), ['Username' => $user->email, 'Password' => 'password'])
                ->assertRedirect()->assertSessionHasNoErrors();
            $this->assertGuest();
            $email = Notification::sent($user, LoginConfirmation::class)->last();
            $this->post($email->reviewUrl(), ['decision' => 'yes'])->assertOk();
            $this->post(route('login.confirmation.verify'), ['code' => $email->code])
                ->assertRedirect(route('dashboard'));
            $this->get($this->settingsUrls($role)[0])->assertOk()->assertSee('data-theme="dark"', false);
            $this->put(route('user.preferences.update'), ['theme' => 'light', 'font_size' => 'normal'])
                ->assertRedirect()->assertSessionHasNoErrors();
            $this->get($this->settingsUrls($role)[0])->assertOk()->assertSee('data-theme="light"', false);
        }
    }

    public function test_invalid_preferences_and_anonymous_requests_cannot_change_saved_values(): void
    {
        $user = $this->makeUser('admin');
        $this->actingAs($user)->put(route('user.preferences.update'), [
            'theme' => 'invalid', 'font_size' => 'invalid',
        ])->assertSessionHasErrors(['theme', 'font_size']);
        $this->assertSame('light', $user->fresh()->theme);
        $this->post(route('logout'));
        Auth::forgetGuards();
        $this->put(route('user.preferences.update'), ['theme' => 'dark', 'font_size' => 'xl'])
            ->assertRedirect(route('login'));
        $this->assertSame('light', $user->fresh()->theme);
    }

    public function test_shared_sidebar_scroll_styles_cover_every_role_and_keep_navigation_scrollable(): void
    {
        $css = file_get_contents(public_path('css/sidebar-scroll.css'));

        $this->assertNotFalse($css);
        $this->assertStringContainsString('overflow-y: auto', $css);
        $this->assertStringContainsString('scrollbar-width: none', $css);
        $this->assertStringContainsString('-ms-overflow-style: none', $css);
        $this->assertStringContainsString('.sidebar::-webkit-scrollbar', $css);
        $this->assertStringContainsString('--sidebar-expanded-width: 272px', $css);
        $this->assertStringContainsString('--sidebar-collapsed-width: 68px', $css);
        $this->assertStringContainsString('.sidebar-flyout', $css);
        $this->assertStringContainsString('color: #ef4444', $css);
        $this->assertStringContainsString('flex-direction: column', $css);
        $this->assertStringContainsString('.nav-dropdown-toggle > i:first-child', $css);

        foreach (['layout', 'citizen', 'admin', 'superadmin'] as $layout) {
            $view = file_get_contents(resource_path('views/templates/'.$layout.'.blade.php'));

            $this->assertNotFalse($view);
            $this->assertStringContainsString('css/sidebar-scroll.css', $view);
            $this->assertStringContainsString('role="navigation"', $view);
            $this->assertStringContainsString('tabindex="0"', $view);
            $this->assertStringContainsString('class="sidebar-nav"', $view);
            $this->assertStringContainsString('class="sidebar-brand"', $view);
            $this->assertStringContainsString('class="bx bx-chevron-left"', $view);
            $this->assertStringContainsString("templates.partials.sidebar-account", $view);
        }

        $bhwMobile = file_get_contents(public_path('js/bhw-mobile.js'));
        $this->assertNotFalse($bhwMobile);
        $this->assertStringContainsString('toggle.querySelector(\'i\').className', $bhwMobile);

        $navigation = file_get_contents(public_path('js/sidebar-navigation.js'));
        $this->assertNotFalse($navigation);
        $this->assertStringContainsString('document.body.appendChild(menu)', $navigation);
        $this->assertStringContainsString('ArrowDown', $navigation);
        $this->assertStringContainsString('pointerenter', $navigation);
        $this->assertStringContainsString('Escape', $navigation);
        $this->assertStringContainsString('if (!dropdown || !menuButton || !menu) return;', $navigation);

        $account = file_get_contents(resource_path('views/templates/partials/sidebar-account.blade.php'));
        $this->assertNotFalse($account);
        $this->assertStringContainsString('$accountUser->name', $account);
        $this->assertStringContainsString('$accountRole', $account);
        $this->assertStringContainsString('route(\'logout\')', $account);
        $this->assertStringContainsString('@csrf', $account);
        $this->assertStringContainsString('class="logout-form sidebar-account-logout"', $account);

        $bhwLayout = file_get_contents(resource_path('views/templates/layout.blade.php'));
        $this->assertNotFalse($bhwLayout);
        $this->assertStringContainsString('id="bhwReportsMenu"', $bhwLayout);
        $this->assertStringContainsString('route(\'bhw.analytics\')', $bhwLayout);
        $this->assertStringContainsString('route(\'bhw.reports\')', $bhwLayout);
        $this->assertStringNotContainsString('has-active-page', $bhwLayout);

        $bhwSidebarCss = file_get_contents(public_path('css/bhw/sidebar.css'));
        $this->assertNotFalse($bhwSidebarCss);
        $this->assertStringNotContainsString('--bhw-rail', $bhwSidebarCss);
        $this->assertStringNotContainsString('padding: 0 calc(', $bhwSidebarCss);
    }

    public function test_shared_assets_cover_representative_role_sections(): void
    {
        $this->withoutExceptionHandling();
        $empty = new LengthAwarePaginator([], 0, 10);
        $citizen = new \App\Models\citizens([
            'Citizen_FName' => 'Sample', 'Citizen_LName' => 'Resident',
            'Citizen_Purok' => 'Purok 1', 'Citizen_BirthDate' => '1990-01-01',
        ]);
        $citizen->id = 1;
        foreach (['vaccinations', 'vaccinationSchedules', 'healthRecords', 'maintenanceRecords', 'medicationRecords'] as $relation) {
            $citizen->setRelation($relation, collect());
        }
        $citizen->setRelation('family', null)->setRelation('subgroup', null);
        $purok = new \App\Models\Purok(['name' => 'Purok 1', 'description' => 'Sample area']);
        $purok->id = 1;
        $purok->families_count = 0;
        $purok->subgroups_count = 1;
        $purok->purge_citizens_count = 0;
        $worker = $this->makeUser('bhw');
        $subgroup = new \App\Models\PurokSubgroup(['name' => 'Subgroup A', 'purok_id' => 1]);
        $subgroup->id = 1;
        $subgroup->families_count = 0;
        $subgroup->purge_citizens_count = 0;
        $subgroup->setRelation('purok', $purok)->setRelation('bhws', collect([$worker]));
        $purok->setRelation('subgroups', collect([$subgroup]));
        $announcement = new \App\Models\Announcement([
            'title' => 'Community Health Notice', 'description' => 'Sample health advisory content.',
            'content' => 'Sample health advisory content.', 'created_at' => now(),
        ]);
        $announcement->id = 1;
        $announcement->created_at = now();
        $announcement->setRelation('images', collect());
        $data = [
            'puroks' => collect(), 'subgroups' => collect(), 'bhws' => collect(),
            'demographicsMapData' => [], 'citizens' => $empty, 'families' => collect(),
            'availableCitizens' => collect(), 'referrals' => $empty, 'recent' => collect(),
            'announcements' => collect([$announcement]), 'citizen' => $citizen,
            'qrImage' => '', 'healthShare' => null, 'vaccinationSchedulingEnabled' => true,
            'publicHealthIdEnabled' => false,
            'canEdit' => true, 'vaccinationEligibilityOptions' => [], 'availableMedicines' => $empty,
            'calendarVaccineOptions' => [], 'calendarVaccine' => '', 'calendarPuroks' => collect(),
            'calendarCitizens' => collect(), 'canViewDiseaseAnalytics' => true,
            'defaultExportFields' => [], 'exportFieldGroups' => [], 'exportFieldDefinitions' => [],
            'citizenDisplayIds' => [], 'citizenTrends' => [], 'dashboardTrends' => [],
            'supplyTrends' => [], 'batchReleases' => collect(), 'groupedSupplies' => collect(),
            'supplies' => collect(),
            'batchReleaseCitizens' => collect(), 'batchReleaseSupplies' => collect(),
            'upcomingEvents' => collect(), 'lowStockSupplies' => collect(),
            'recentReferrals' => collect(), 'recentAnnouncements' => collect([$announcement]),
            'purokHeatmapData' => [], 'recentLogs' => collect(), 'activeSessions' => collect(),
            'auditLogs' => $empty, 'users' => $empty, 'bhwUsers' => collect(),
            'features' => [], 'availableSections' => ['citizens' => 'Citizens'],
            'selectedSections' => ['citizens'], 'categories' => collect(), 'diagnoses' => [],
            'vaccineTypes' => [], 'reportFilterSummary' => 'None', 'citizensReport' => collect(),
            'reportFilterOptions' => [], 'includeGraphics' => false,
            'includeSummary' => false, 'includeSexList' => false, 'sexCitizenList' => collect(),
            'includeAgeList' => false, 'ageCitizenList' => collect(),
            'includePregnancyList' => false, 'pregnancyCitizenList' => collect(),
            'announcement' => $announcement, 'returnUrl' => '/citizen/dashboard', 'source' => 'dashboard',
            'showArchived' => false, 'healthTrend' => [], 'monthLabels' => [], 'purokCounts' => [],
            'inventoryRisk' => [], 'referralMonthlyCounts' => [], 'topInventory' => collect(),
            'recentEvents' => collect(), 'recentSupplyActivity' => collect(),
            'categoryLabels' => [], 'categoryValues' => [], 'popularDisease' => null,
        ];
        foreach (['totalCitizens', 'totalInventoryUnits', 'totalInventory', 'totalReferrals',
            'upcomingEventsCount', 'totalPosts', 'thisMonth', 'urgentAlerts', 'kids', 'adults',
            'seniors', 'bhwCount', 'lowStockCount', 'writeCount', 'readCount', 'noneCount',
            'activeUserCount', 'failedLoginCount', 'archivedCount', 'totalsupply', 'lowStock',
            'wellStocked', 'totalHealthRecords', 'activeMaintenance', 'lowStockItems',
            'outOfStockItems', 'pageViewsToday', 'totalUsers', 'bhwUsersCount',
            'scheduledReleases', 'claimedReleases'] as $key) {
            $data[$key] = 0;
        }
        $trend = ['state' => 'neutral', 'icon' => '', 'value' => '0'];
        $data['dashboardTrends'] = array_fill_keys(['citizens', 'inventory', 'referrals', 'diagnoses'], $trend);
        $data['dashboardDiagnosis'] = [
            'scope' => 'Fixture citizens', 'rankingLabels' => [], 'rankingRecords' => [],
            'monthlyLabels' => [], 'monthlyRecords' => [], 'monthlyCitizens' => [],
            'forecast' => app(\App\Services\DiagnosisRecordWorkloadForecaster::class)->forecast([]),
            'forecastLabels' => [], 'observed' => [], 'estimated' => [],
        ];
        $data['citizenTrends'] = array_fill_keys(['total', 'kids', 'adults', 'seniors'], $trend);
        $data['supplyTrends'] = array_fill_keys(['total', 'low', 'well'], $trend);
        $data['purokCounts'] = collect();
        $data['inventoryRisk'] = collect();
        $data['healthTrend'] = collect();
        $data['monthLabels'] = collect();
        $data['referralMonthlyCounts'] = collect();
        $data['puroks'] = collect([$purok]);
        $data['subgroups'] = collect([$subgroup]);
        $data['bhws'] = collect([$worker]);
        foreach (['adminActivityLogs', 'securityLogs', 'citizenLogs', 'supplyLogs',
            'healthRecordLogs', 'announcementLogs', 'eventLogs',
            'referralLogs', 'maintenanceLogs', 'releaseLogs'] as $key) {
            $data[$key] = $empty;
        }
        foreach (['admins', 'staff', 'forecast', 'citizenAdditions', 'citizenDetailEdits',
            'currentDiagnosisCount', 'currentMaintenanceCount', 'currentVaccinationCount',
            'currentCount', 'previousCount'] as $key) {
            $data[$key] = 0;
        }
        $data['period'] = 'last7';
        $data['periodStart'] = now()->subDays(6);
        $data['periodEnd'] = now();
        $data['periodLabel'] = 'Last 7 days';
        $data['filters'] = [];
        $data['supplyRecommendations'] = collect();
        $data['forecastAvailable'] = false;
        $data['forecastStatusLabel'] = 'Waiting for sufficient data';
        $data['forecastStatusMessage'] = 'No activity records in this fixture.';
        $data['minimumForecastRecords'] = 10;
        $data['diseaseMonitoringData'] = array_fill_keys(['privacySuppressed', 'previousSuppressed',
            'missingLocationSuppressed', 'missingDateSuppressed'], false) + array_fill_keys([
            'totalRecords', 'uniqueCitizens', 'previousChange', 'previousRecords',
            'missingLocationRecords', 'missingDateRecords'], 0) + array_fill_keys([
            'diagnosisOptions', 'availablePuroks', 'availableSubgroups', 'diagnosisRankings',
            'mapAreas', 'areaRankings'], []);
        foreach (['diagnosisOptions', 'availablePuroks', 'availableSubgroups', 'diagnosisRankings', 'areaRankings'] as $key) {
            $data['diseaseMonitoringData'][$key] = collect();
        }
        $data['diseaseMonitoringData']['trend'] = [
            'granularity' => 'day', 'labels' => [], 'recordCounts' => [], 'citizenCounts' => [],
        ];
        $pages = [
            'bhw' => ['home', 'citizen', 'addcitizen', 'citizen_show', 'healthrecord', 'analytics', 'calendar', 'announcements', 'qr_scanner',
                'referrals/index', 'referrals/create', 'reports', 'families/show', 'supplies',
                'citizendetails', 'ecard', 'announcement_create', 'supply_create', 'logs', 'referral', 'archive'],
            'admin' => ['admin_home', 'admin_analytics', 'admin_users', 'admin_supplies', 'admin_logs', 'user_create', 'demographics', 'permissions', 'archive'],
            'superadmin' => ['dashboard', 'system-analytics', 'system-connections', 'users', 'audit-logs'],
            'citizen' => ['dashboard', 'calendar', 'announcements', 'announcement-detail', 'ecard'],
        ];
        foreach ($pages as $role => $views) {
            $user = $this->makeUser($role);
            if (getenv('BHEAMS_SUPPLY_FIXTURES') && in_array($role, ['bhw', 'admin'], true)) {
                DB::table('user_permissions')->insert(['user_id' => $user->id, 'feature' => 'supplies', 'access' => 'write']);
            }
            if (getenv('BHEAMS_MANAGEMENT_FIXTURES') && $role === 'bhw') {
                DB::table('user_permissions')->insert(['user_id' => $user->id, 'feature' => 'family', 'access' => 'write']);
            }
            $user->update(['theme' => 'dark', 'font_size' => 'normal']);
            foreach ($views as $view) {
                if (($onlyPages = getenv('BHEAMS_APPEARANCE_PAGES'))
                    && !in_array($role . '.' . str_replace('/', '.', $view), explode(',', $onlyPages), true)) {
                    continue;
                }
                $viewData = $data;
                if ($view === 'families/show') {
                    $viewData['families'] = $empty;
                    $viewData['subgroupFilter'] = null;
                    $viewData['subgroupCounts'] = collect();
                    $viewData['search'] = '';
                    $viewData['familyOverview'] = [
                        ['Total Families', 0, 'Registered households'],
                        ['Family Members', 0, 'Citizens assigned to households'],
                        ['With Family Head', 0, 'Households with an assigned head'],
                        ['New Families', 0, 'Registered in the last 14 days'],
                    ];
                    if (getenv('BHEAMS_MANAGEMENT_FIXTURES')) {
                        $family = new \App\Models\Family(['family_name' => 'Sample Household', 'head_id' => $citizen->id]);
                        $family->id = 1;
                        $family->family_code = 'F1A-0001';
                        $family->setRelation('purok', $purok)->setRelation('subgroup', $subgroup)
                            ->setRelation('members', collect([$citizen]))->setRelation('head', $citizen);
                        $viewData['families'] = new LengthAwarePaginator([$family], 1, 10);
                        $viewData['puroks'] = collect([$purok]);
                        $viewData['subgroupCounts'] = collect([$subgroup->id => 65]);
                        $viewData['familyOverview'] = [
                            ['Total Families', 65, 'Registered households'],
                            ['Family Members', 254, 'Citizens assigned to households'],
                            ['With Family Head', 64, 'Households with an assigned head'],
                            ['New Families', 65, 'Registered in the last 14 days'],
                        ];
                    }
                }
                if ($view === 'citizen' && getenv('BHEAMS_MANAGEMENT_FIXTURES')) {
                    $viewData['totalCitizens'] = 2399;
                    $viewData['kids'] = 684;
                    $viewData['adults'] = 1465;
                    $viewData['seniors'] = 244;
                }
                if ($view === 'referrals/index') {
                    $viewData['referrals'] = $empty;
                }
                if ($view === 'referrals/create') {
                    $viewData['referral'] = new \App\Models\Referral(['referred_at' => now()]);
                }
                if (getenv('BHEAMS_SUPPLY_FIXTURES') && in_array($view, ['supplies', 'admin_supplies'], true)) {
                    $viewData['supplies'] = collect([
                        new \App\Models\Supply(['id' => 101, 'name' => 'Paracetamol', 'category' => 'Medicine', 'quantity' => 12,
                            'item_number' => 'PACK-101', 'serial_number' => 'SERIAL-101', 'supplier' => 'Test supplier',
                            'expiration_date' => '2030-01-01', 'updated_at' => now(), 'min_stock' => 5]),
                        new \App\Models\Supply(['id' => 102, 'name' => 'Empty Supply', 'category' => 'Medical Supplies',
                            'quantity' => 0, 'updated_at' => now(), 'min_stock' => 5]),
                    ])->each(function ($supply, $index) { $supply->id = 101 + $index; });
                    if (getenv('BHEAMS_SUPPLY_VARIANT_FIXTURES')) {
                        $viewData['supplies']->first()->fill(['dosage_form' => 'Tablet', 'strength' => '500 mg']);
                        $liquid = new \App\Models\Supply([
                            'name' => 'Paracetamol', 'category' => 'Medicine', 'quantity' => 3,
                            'dosage_form' => 'Suspension', 'strength' => '250 mg/5 mL',
                            'item_number' => 'PACK-103', 'expiration_date' => '2030-01-01',
                            'updated_at' => now(), 'min_stock' => 5,
                        ]);
                        $liquid->id = 103;
                        $viewData['supplies']->push($liquid);
                    }
                }
                if ($role === 'admin' && $view === 'admin_analytics') {
                    $viewData['bhwUsers'] = 0;
                    $viewData['workloadForecast'] = app(\App\Services\DiagnosisRecordWorkloadForecaster::class)->forecast([]);
                    $viewData['undatedHealthRecordCount'] = 0;
                    $viewData['workloadForecastLabels'] = [];
                    $viewData['workloadChartLabels'] = [];
                    $viewData['workloadRecordedValues'] = [];
                    $viewData['workloadForecastValues'] = [];
                }
                if ($view === 'archive') {
                    $archiveConfig = new \ReflectionClass(\App\Http\Controllers\ArchiveController::class);
                    $archiveTypes = $archiveConfig->getConstant('TYPES');
                    $archiveAllowed = $archiveConfig->getConstant('ROLE_TYPES')[$role];
                    $viewData += [
                        'layout' => $role === 'admin' ? 'templates.admin' : 'templates.layout',
                        'tabs' => collect($archiveAllowed)->mapWithKeys(fn ($key) => [$key => ['label' => $archiveTypes[$key]['label'], 'count' => 0]])->all(),
                        'indexRoute' => $role === 'admin' ? 'admin.archive.index' : 'archive.index',
                        'type' => end($archiveAllowed), 'items' => $empty,
                    ];
                }
                $viewName = $view === 'archive' ? 'archive.index' : $role . '.' . str_replace('/', '.', $view);
                $path = '/_appearance-test/' . $role . '/' . str_replace('/', '-', $view);
                $testRoute = Route::middleware('web')->get($path, fn () => view($viewName, $viewData));
                if ($role === 'citizen' && $view === 'dashboard') {
                    $testRoute->name('citizen.dashboard');
                }
                $response = $this->actingAs($user)->get($path)->assertOk()
                    ->assertSee('css/theme.css')->assertSee('js/appearance.js')
                    ->assertSee('css/sidebar-scroll.css', false)
                    ->assertSee('role="navigation"', false)
                    ->assertSee('tabindex="0"', false)
                    ->assertSee('data-theme="dark"', false);
                if ($directory = getenv('BHEAMS_APPEARANCE_FIXTURES')) {
                    if (!is_dir($directory)) {
                        mkdir($directory, 0777, true);
                    }
                    file_put_contents($directory . '/' . $role . '-' . str_replace('/', '-', $view) . '.html', $response->getContent());
                    file_put_contents($directory . '/' . $role . '-' . str_replace('/', '-', $view) . '.headers.json', json_encode([
                        'Content-Security-Policy' => $response->headers->get('Content-Security-Policy'),
                        'Cache-Control' => $response->headers->get('Cache-Control'),
                    ], JSON_PRETTY_PRINT));
                }
            }
        }
    }

    public function test_password_updates_validate_current_password_confirmation_and_length_for_every_role(): void
    {
        foreach (['bhw', 'admin', 'superadmin', 'citizen'] as $role) {
            $user = $this->makeUser($role);
            $this->actingAs($user);
            $url = route('user.password.update');
            foreach ([
                ['current_password' => 'wrong', 'password' => 'NewPassword123!', 'password_confirmation' => 'NewPassword123!'],
                ['current_password' => 'password', 'password' => 'NewPassword123!', 'password_confirmation' => 'mismatch'],
                ['current_password' => 'password', 'password' => 'short', 'password_confirmation' => 'short'],
            ] as $payload) {
                $this->put($url, $payload)->assertSessionHasErrors();
                $this->assertTrue(Hash::check('password', $user->fresh()->password));
            }
            $this->put($url, ['current_password' => 'password', 'password' => 'NewPassword123!', 'password_confirmation' => 'NewPassword123!'])
                ->assertSessionHas('password_success');
            $this->assertTrue(Hash::check('NewPassword123!', $user->fresh()->password));
            $this->assertFalse((bool) $user->fresh()->must_change_password);
            $this->get(route('settings'))->assertOk()->assertSee('Password changed successfully.');
        }
    }

    public function test_email_verification_can_be_sent_and_signed_link_marks_email_verified(): void
    {
        $user = $this->makeUser('bhw');
        $this->actingAs($user)->from(route('settings'))->post(route('verification.send'))
            ->assertRedirect(route('settings'))->assertSessionHas('success');
        Notification::assertSentTo($user, VerifyEmail::class);
        $email = Notification::sent($user, VerifyEmail::class)->last();
        $this->get($email->toMail($user)->actionUrl)->assertRedirect(route('settings'));
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->get(route('settings'))->assertOk()->assertSee('Verified')->assertDontSee('Send Verification Email');
    }

    public function test_email_delivery_failures_show_a_useful_message_on_settings(): void
    {
        $user = $this->makeUser('bhw');
        Notification::shouldReceive('send')->once()->andThrow(new \RuntimeException('Mail unavailable'));
        $this->actingAs($user)->from(route('settings'))->post(route('verification.send'))
            ->assertRedirect(route('settings'))->assertSessionHas('error');
        $this->get(route('settings'))->assertOk()->assertSee('The verification email could not be sent.');
    }

    private function makeUser(string $role): User
    {
        return User::create([
            'name' => ucfirst($role) . ' Theme Test',
            'email' => $role . '-' . User::count() . '@example.test',
            'password' => 'password', 'role' => $role,
            'theme' => 'light', 'font_size' => 'normal', 'must_change_password' => false,
        ]);
    }

    private function settingsUrls(string $role): array
    {
        return match ($role) {
            'admin' => [route('admin.settings'), route('settings')],
            'superadmin' => [route('superadmin.system.settings'), route('settings')],
            'citizen' => [route('citizen.settings')],
            default => [route('settings')],
        };
    }
}
