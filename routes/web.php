<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;

use App\Http\Controllers\UserController;
use App\Http\Controllers\CitizenController;
use App\Http\Controllers\HealthRecordController;
use App\Http\Controllers\SupplyController;
use App\Http\Controllers\CitizenSupplyController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\LogController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\QRScannerController;
use App\Http\Controllers\MedicalTerminologyController;
use App\Http\Controllers\CitizenHealthShareController;
use App\Http\Controllers\AdminAnalytics;
use App\Http\Controllers\AdminLogController;
use App\Http\Controllers\AdminSettings;
use App\Http\Controllers\VehicleLogController;
use App\Http\Controllers\AdminUserManagementController;
use App\Http\Controllers\ReferralController;
use App\Http\Controllers\SuperAdmin\SuperAdminController;
use App\Http\Controllers\FamilyController;
use App\Http\Controllers\AdminPermissionController;
use App\Http\Controllers\BhwHomeController;
use App\Http\Controllers\BhwReportController;
use App\Http\Controllers\BhwAnalyticsController;
use App\Http\Controllers\ArchiveController;

use App\Models\citizens;
use App\Models\HealthRecord;
use App\Models\Event;
use App\Models\Supply;
use App\Models\Referral;
use App\Models\Announcement;
use App\Models\VaccinationRecord;
use App\Models\MedicationRecord;
use App\Models\MaintenanceRecord;
use Illuminate\Support\Facades\DB;

use App\Http\Controllers\SuperAdmin\UserAnalyticsController;
use App\Http\Controllers\SuperAdmin\WebsitePerformanceController;
use App\Http\Controllers\SuperAdmin\SystemAnalyticsController;
use App\Http\Controllers\SuperAdmin\SystemConnectionsController;
use App\Http\Controllers\SuperAdmin\AdminAuditLogController;
use App\Http\Controllers\Auth\ForcePasswordChangeController;
use App\Http\Controllers\UserPreferenceController;
use App\Http\Controllers\PublicAssetController;
use App\Http\Controllers\PushSubscriptionController;

/*
|--------------------------------------------------------------------------
| PUBLIC ROUTES
|--------------------------------------------------------------------------
*/

// Public QR landing page. It never exposes private medical records.
Route::get('/health-id/{token}', [QRScannerController::class, 'publicHealthId'])
    ->whereUuid('token')
    ->middleware('throttle:60,1')
    ->name('health-id.public');
Route::get('/health-id/{token}/summary', [QRScannerController::class, 'publicHealthSummary'])
    ->whereUuid('token')
    ->middleware('throttle:60,1')
    ->name('health-id.summary');
Route::view('/health-scanner', 'public.qr-scanner')
    ->name('public.qr-scanner');
// Old path overlaps the server's real public/ folder on some hosts; keep it working via redirect.
Route::redirect('/public/qr-scanner', '/health-scanner');

// Legacy QR links printed before the public Health ID existed. Signed-in BHWs keep the
// internal view; everyone else lands on the public Health ID instead of the login page.
Route::get('/citizen/qr/{token}', function (string $token) {
    $user = Auth::user();

    if ($user && strtolower(trim($user->role)) === 'bhw' && ! $user->must_change_password) {
        return app(CitizenController::class)->showElectronicCardByToken($token);
    }

    return redirect()->route('health-id.public', ['token' => $token]);
})->whereUuid('token')->middleware('throttle:60,1')->name('bhw.citizen.qr');

Route::get('/', function () {
    $recentEvents = Event::whereDate('start', '>=', now()->subWeeks(2))->orderByDesc('start')->take(5)->get();
    $recentAnnouncements = Announcement::with('images')
        ->whereHas('images')
        ->latest()
        ->take(5)
        ->get();

    return view('citizenhome', compact('recentEvents', 'recentAnnouncements'));
})->name('landing');

Route::get('/publiccalendar', function () {
    return app(EventController::class)->publicindex();
})->name('publiccalendar');

Route::get('/publicevents', function () {
    return app(EventController::class)->fetchEvents();
})->name('publicevents');

Route::get('/publicannouncements', [AnnouncementController::class, 'publicIndex'])->name('public.announcements');
Route::get('/publicannouncements/{announcement}', [AnnouncementController::class, 'publicShow'])->name('public.announcements.show');

Route::get('/contactdirectory', fn () => view('citizencontactdirectory'))->name('contactdirectory');

Route::get('/login', fn () => view('login'))->name('login');

Route::get('/forgot-password', [\App\Http\Controllers\PasswordResetController::class, 'showRequestForm'])->name('password.request');
Route::post('/forgot-password', [\App\Http\Controllers\PasswordResetController::class, 'sendLink'])->middleware('throttle:5,1')->name('password.email');
Route::get('/reset-password/{token}', [\App\Http\Controllers\PasswordResetController::class, 'showResetForm'])->name('password.reset');
Route::post('/reset-password', [\App\Http\Controllers\PasswordResetController::class, 'reset'])->middleware('throttle:5,1')->name('password.update');
Route::get('/site-logo', [PublicAssetController::class, 'logo'])->name('site.logo');
Route::get('/site-favicon.png', [PublicAssetController::class, 'favicon'])->name('site.favicon');
Route::get('/announcement-image/{path}', [PublicAssetController::class, 'announcementImage'])
    ->where('path', '.*')
    ->name('announcement.image');

Route::post('/login', [UserController::class, 'login'])->middleware(['guest', 'throttle:20,1,login-password:'])->name('login.submit');

Route::middleware('guest')->controller(\App\Http\Controllers\LoginConfirmationController::class)->group(function () {
    Route::get('/login/confirmation', 'show')->name('login.confirmation');
    Route::post('/login/confirmation', 'verify')->middleware('throttle:10,1,login-code:')->name('login.confirmation.verify');
    Route::post('/login/confirmation/approved', 'approved')->middleware('throttle:30,1,login-approval:')->name('login.confirmation.approved');
    Route::post('/login/confirmation/resend', 'resend')->middleware('throttle:5,1,login-resend:')->name('login.confirmation.resend');
    Route::post('/login/confirmation/cancel', 'cancel')->name('login.confirmation.cancel');
});
// Email review can happen on a different device or in an already signed-in browser.
Route::get('/login/review/{challenge}', [\App\Http\Controllers\LoginConfirmationController::class, 'review'])
    ->middleware(['signed', 'throttle:30,1,login-review:'])->name('login.confirmation.review');
Route::post('/login/review/{challenge}', [\App\Http\Controllers\LoginConfirmationController::class, 'decide'])
    ->middleware(['signed', 'throttle:10,1,login-decision:'])->name('login.confirmation.decide');

Route::post('/logout', [UserController::class, 'logout'])->name('logout');

/*
|--------------------------------------------------------------------------
| CENTRAL REDIRECTION HUB (Post-Login)
|--------------------------------------------------------------------------
*/
Route::get('/dashboard', function () {
    /** @var \App\Models\User $user */
    $user = Auth::user();

    if (!$user) {
        return redirect()->route('login');
    }

    return match (strtolower(trim($user->role))) {
        'superadmin' => redirect()->route('superadmin.dashboard'),
        'admin' => redirect()->route('admin.home'),
        'bhw' => redirect()->route('home'),
        'citizen' => redirect()->route('citizen.dashboard'),
        default => redirect()->route('landing'),
    };
})->middleware(['auth'])->name('dashboard');

/*
|--------------------------------------------------------------------------
| CITIZEN ROUTES (Placed first to avoid wildcard URI collisions)
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'password.changed'])->prefix('citizen')->name('citizen.')->group(function () {
    Route::get('/dashboard', function () {
        $user = auth()->user();

        if (!$user->isCitizen() && !$user->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        $announcements = Announcement::with('images')->latest()->take(5)->get();
        $citizen = null;
        $maintenanceRecords = collect();
        $publicHealthIdEnabled = false;

        if ($user->citizen_id) {
            $citizen = citizens::with([
                'vaccinations',
                'vaccinationSchedules' => fn ($query) => $query->where('status', 'scheduled')->orderBy('scheduled_date'),
                'medications',
                'healthRecords',
                'maintenanceRecords' => fn ($query) => $query->latest(),
            ])
                ->where('id', $user->citizen_id)->first();

            if ($citizen) {
                // Query by the linked citizen ID directly, rather than relying only on eager loading.
                $maintenanceRecords = MaintenanceRecord::where('citizen_id', $citizen->id)
                    ->latest()
                    ->get();
                $publicHealthIdEnabled = (bool) $citizen->public_health_id_enabled;
            }
        }

        $qrImage = $citizen
            ? app(\App\Http\Controllers\CitizenController::class)
                ->makeCitizenQrImage($citizen)
            : null;
        $vaccinationSchedulingEnabled = \App\Models\SystemSetting::boolean('vaccination_scheduling_enabled', true);

        return view('citizen.dashboard', compact(
            'announcements',
            'citizen',
            'maintenanceRecords',
            'qrImage',
            'vaccinationSchedulingEnabled',
            'publicHealthIdEnabled'
        ));
    })->name('dashboard');
    Route::post('/health-sharing', [CitizenHealthShareController::class, 'grant'])
        ->name('health-sharing.grant');
    Route::delete('/health-sharing', [CitizenHealthShareController::class, 'revoke'])
        ->name('health-sharing.revoke');

    // Citizen Supplies Overview
    Route::get('/supplies', [CitizenSupplyController::class, 'index'])->name('supplies');

    // Citizen Calendar
    Route::get('/calendar', function () {
        $user = auth()->user();

        if (!$user->isCitizen() && !$user->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        return view('citizen.calendar');
    })->name('calendar');

    // Keep the legacy vaccination page route pointed at the existing health records section.
    Route::get('/vaccination', function () {
        $user = auth()->user();

        if (!$user->isCitizen() && !$user->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        return redirect()->to(route('citizen.dashboard') . '#health-information');
    })->name('vaccination');

    // Citizen Announcements Route
    Route::get('/announcements', function () {
        $user = auth()->user();

        if (!$user->isCitizen() && !$user->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        $announcements = Announcement::with('images')->latest()->get();

        return view('citizen.announcements', compact('announcements'));
    })->name('announcements');

    //  STATIC ROUTE PLACED SAFELY AT THE TOP OF THE PREFIX GROUP
    Route::get('/my-health-card', [CitizenController::class, 'citizenViewECard'])->name('ecard');
    Route::get('/settings', [UserPreferenceController::class, 'edit'])->name('settings');
    Route::put('/settings/photo', [CitizenController::class, 'updateOwnPhoto'])->name('photo.update');

    // Citizen Announcement Details
Route::get('/announcements/{announcement}', function (\Illuminate\Http\Request $request, \App\Models\Announcement $announcement) {
    $user = auth()->user();

    if (!$user->isCitizen() && !$user->isSuperAdmin()) {
        abort(403, 'Unauthorized action.');
    }

    $source = in_array($request->query('from'), ['dashboard', 'announcements'], true)
        ? $request->query('from')
        : 'dashboard';
    $scroll = $request->query('scroll');
    $scroll = is_string($scroll) && ctype_digit($scroll)
        ? min((int) $scroll, 10000000)
        : null;
    $returnParameters = $scroll === null ? [] : ['scroll' => $scroll];
    $returnUrl = route(
        $source === 'announcements' ? 'citizen.announcements' : 'citizen.dashboard',
        $returnParameters
    );

    if ($source === 'dashboard') {
        $returnUrl .= '#announcements';
    }

    return view('citizen.announcement-detail', compact('announcement', 'returnUrl', 'source'));
})->name('announcements.show');

});


/*
|--------------------------------------------------------------------------
| BHW ROUTES
|--------------------------------------------------------------------------
*/

Route::post('/medical-terminology/search', [MedicalTerminologyController::class, 'search'])
    ->middleware(['auth', 'password.changed', 'throttle:60,1'])
    ->name('bhw.medical-terminology.search');

Route::middleware(['auth', 'role:bhw', 'password.changed'])->group(function () {

    Route::get('/home', [BhwHomeController::class, 'index'])->name('home');

    Route::get('/citizenlist', fn () => app(CitizenController::class)->index(request()))->name('citizenlist');
    Route::get('/addcitizen', function () {
        $puroks = \App\Models\Purok::orderedWithSubgroups();
        $families = \App\Models\Family::with(['purok', 'subgroup'])->orderBy('family_name')->get();

        return view('bhw.addcitizen', compact('puroks', 'families'));
    })->name('citizen.add');

    Route::post('/citizen-store', fn () => app(CitizenController::class)->store(request()))->name('citizen.store');

    // Electronic Health & Vaccination Card Routes (NEW)
    Route::get('/citizen/{id}/e-card', [CitizenController::class, 'showElectronicCard'])->name('bhw.citizen.ecard');
    Route::post('/citizen/{id}/vaccination', fn ($id) => app(CitizenController::class)->storeVaccination(
        request(),
        app(\App\Services\VaccinationRecording::class),
        $id
    ))->name('citizen.vaccination.store');
    Route::delete('/citizen/{citizenId}/vaccination-record/{recordId}', [CitizenController::class, 'deleteVaccinationRecord'])->name('citizen.vaccination.delete');
    Route::post('/vaccination-schedules', [CitizenController::class, 'scheduleVaccination'])->name('citizen.vaccination.schedule');
    Route::post('/citizen/{id}/vaccination-schedule/{scheduleId}/administer', [CitizenController::class, 'administerVaccinationSchedule'])->name('citizen.vaccination.schedule.administer');
    Route::post('/citizen/{id}/medication', [CitizenController::class, 'storeMedication'])->name('citizen.medication.store');
    Route::post('/citizen/{id}/password-reset', [CitizenController::class, 'resetCitizenPassword'])->middleware('throttle:5,1')->name('citizen.password.reset');

    Route::get('/citizen/{id}', fn ($id) => app(CitizenController::class)->show($id))->name('citizen.show');
    Route::get('/citizendetails/{id}', fn ($id) => app(CitizenController::class)->citizendetails($id))->name('citizendetails');
    Route::delete('/citizen/{id}', fn ($id) => app(CitizenController::class)->destroy($id))->name('citizen.delete');
    Route::put('/citizen/{id}/photo', [CitizenController::class, 'updatePhoto'])->whereNumber('id')->name('citizen.photo.bhw-update');
    Route::put('/citizen/{id}', fn ($id) => app(CitizenController::class)->update(request(), $id))->name('citizen.update');


    // Health Records
    Route::get('/healthrecord', [HealthRecordController::class, 'index'])->name('healthrecord');
    Route::get('/reports', [BhwReportController::class, 'index'])->name('bhw.reports');
    Route::get('/analytics', [BhwAnalyticsController::class, 'index'])->name('bhw.analytics');
    Route::post('/health-record/store', [CitizenController::class, 'storeHealthRecord'])->name('health.record.store');
    Route::post('/health-record/{id}/delete', [CitizenController::class, 'deleteHealthRecord'])->name('health.record.delete');
    Route::post('/health-record/maintenance', [CitizenController::class, 'storeMaintenance'])->name('health.maintenance.store');
    Route::delete('/health-record/maintenance/{id}', [CitizenController::class, 'deleteMaintenanceRecord'])->name('health.maintenance.delete');
    Route::get('/health-record/{id}', [HealthRecordController::class, 'show'])->name('health.record.show');

    // Supplies
    Route::get('/supplies', fn (\Illuminate\Http\Request $request) => app(SupplyController::class)->index($request))->name('supplies.index');
    Route::get('/supplies/create', [SupplyController::class, 'create'])->name('supplies.create');
    Route::post('/supplies/store', fn () => app(SupplyController::class)->store(request()))->name('supplies.store');
    Route::post('/supplies/deposit', fn () => app(SupplyController::class)->deposit(request()))->name('supplies.deposit');
    Route::post('/supplies/release', fn () => app(SupplyController::class)->release(request()))->name('supplies.release');
    Route::delete('/supplies/batch/{id}', [SupplyController::class, 'destroy'])->name('supplies.destroy');
    Route::post('/supplies/item/withdraw', [SupplyController::class, 'withdrawItem'])->name('supplies.item.withdraw');
    Route::post('/supplies/batch/withdraw', [SupplyController::class, 'withdrawBatch'])->name('supplies.batch.withdraw');

    // Announcements
    Route::get('/announcements', fn () => app(AnnouncementController::class)->index())->name('announcements');
    Route::post('/announcements/store', fn () => app(AnnouncementController::class)->store(request()))->name('announcements.store');
    Route::delete('/announcements/{announcement}', [AnnouncementController::class, 'destroy'])->name('announcements.destroy');
    Route::post('/announcements/{announcement}/images/{image}', [AnnouncementController::class, 'updateImage'])->name('announcements.images.update');
    Route::get('/announcements/create', fn () => view('bhw.announcement_create'))->name('announcements.create');

    // Logs
    Route::get('/logs', fn () => app(LogController::class)->index())->name('logs.index');

    // Archive (nothing is permanently deleted)
    Route::get('/archive', [ArchiveController::class, 'index'])->name('archive.index');
    Route::post('/archive/{type}/{id}/restore', [ArchiveController::class, 'restore'])->name('archive.restore');

    // Calendar / Events
    Route::get('/calendar', fn () => app(EventController::class)->index());
    Route::get('/events', fn () => app(EventController::class)->fetchEvents());
    Route::post('/events', fn () => app(EventController::class)->storeEvent(request()));
    Route::put('/events/{id}', [EventController::class, 'updateEvent']);
    Route::delete('/events/{id}', fn ($id) => app(EventController::class)->destroy($id));

    Route::post('/vehicle-logs', [VehicleLogController::class, 'store'])->name('vehicle.logs.store');

    // QR Scanner (BHW-only routes; protected by this group's auth + role middleware).
    Route::get('/qr-scanner', [QRScannerController::class, 'index'])->name('qr.scanner');
    Route::get('/qr-scanner/lookup/{token}', [QRScannerController::class, 'lookup'])
        ->name('qr.scanner.lookup');
    Route::post('/qr-scanner/diagnosis', [QRScannerController::class, 'storeDiagnosis'])
        ->name('qr.scanner.diagnosis.store');

    // Excel
    Route::post('/citizen-import', [CitizenController::class, 'import'])->name('citizen.import');

    Route::get('/citizen-export', [CitizenController::class,'export'])->middleware(['throttle:5,1', 'password.confirm:password.confirm,300'])->name('citizen.export');
    Route::get('/citizen-export/pdf', [CitizenController::class, 'exportPdf'])->middleware(['throttle:5,1', 'password.confirm:password.confirm,300'])->name('citizen.export.pdf');
});

Route::middleware(['auth', 'role:bhw', 'password.changed'])->prefix('bhw')->name('bhw.')->group(function () {
    Route::get('/families', [FamilyController::class, 'index'])->name('families.index');
    Route::post('/families', [FamilyController::class, 'store'])->name('families.store');
    Route::post('/families/quick-store', [FamilyController::class, 'storeQuick'])->name('families.quick.store');
    Route::get('/families/{family}', [FamilyController::class, 'show'])->name('families.show');
    Route::post('/families/{family}/members', [FamilyController::class, 'addMember'])->name('families.members.add');
    Route::put('/families/{family}/head', [FamilyController::class, 'setHead'])->name('families.head.set');
    Route::delete('/families/members/{citizenId}', [FamilyController::class, 'removeMember'])->name('families.members.remove');
    Route::delete('/families/{family}', [FamilyController::class, 'archive'])->name('families.archive');
    Route::put('/families/{family}', [FamilyController::class, 'update'])->name('families.update');

});


/*
|--------------------------------------------------------------------------
| ADMIN ROUTES
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'role:admin', 'password.changed'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/home',[AdminSettings::class,'dashboard'])->name('home');
    Route::get('/analytics', [AdminAnalytics::class, 'index'])->name('analytics');
    Route::get('/logs', fn () => app(AdminLogController::class)->index())->name('logs');
    Route::get('/settings', fn () => app(AdminSettings::class)->index())->name('settings');
    Route::get('/supplies', fn (\Illuminate\Http\Request $request) => app(SupplyController::class)->index($request))->name('supplies');
    Route::post('/supplies/deposit', [SupplyController::class, 'deposit'])->name('supplies.deposit');

    Route::get('/users', fn () => app(AdminUserManagementController::class)->index(request()))->name('users');
    Route::post('/users', fn () => app(AdminUserManagementController::class)->store(request()))->name('users.store');
    Route::put('/users/{id}', fn ($id) => app(AdminUserManagementController::class)->update(request(),$id))->name('users.update');
    Route::delete('/users/{id}', fn ($id) => app(AdminUserManagementController::class)->destroy($id))->name('users.delete');
    Route::patch('/users/{id}/restore', fn ($id) => app(AdminUserManagementController::class)->restore($id))->name('users.restore');

    Route::get('/archive', [ArchiveController::class, 'index'])->name('archive.index');
    Route::post('/archive/{type}/{id}/restore', [ArchiveController::class, 'restore'])->name('archive.restore');

    Route::get('/demographics',[AdminSettings::class,'demographicsIndex'])->name('demographics');
    Route::post('/demographics/purok',[AdminSettings::class,'storePurok'])->name('puroks.store');
    Route::delete('/demographics/purok/{id}',[AdminSettings::class,'destroyPurok'])->name('puroks.destroy');
    Route::delete('/demographics/purok/{id}/citizens', [AdminSettings::class, 'permanentlyDeletePurokCitizens'])->name('puroks.citizens.destroy');
    Route::put('/puroks/{id}', [AdminSettings::class, 'updatePurok'])->name('puroks.update');
    Route::put('/demographics/puroks/{purok}/pin', [AdminSettings::class, 'updatePurokPin'])->name('puroks.pin');
    Route::put('/demographics/puroks/{purok}/boundary', [AdminSettings::class, 'updatePurokBoundary'])->name('puroks.boundary');
    Route::delete('/demographics/puroks/{purok}/boundary', [AdminSettings::class, 'destroyPurokBoundary'])->name('puroks.boundary.destroy');

    Route::post('/purok-subgroups', [AdminSettings::class, 'storeSubgroup'])->name('subgroups.store');
    Route::put('/demographics/bhw-assignments', [AdminSettings::class, 'updateBhwAssignments'])->name('bhw-assignments.update');
    Route::put('/purok-subgroups/{id}', [AdminSettings::class, 'updateSubgroup'])->name('subgroups.update'); 
    Route::delete('/purok-subgroups/{id}', [AdminSettings::class, 'destroySubgroup'])->name('subgroups.destroy');
    Route::delete('/purok-subgroups/{id}/citizens', [AdminSettings::class, 'permanentlyDeleteSubgroupCitizens'])->name('subgroups.citizens.destroy');
    Route::put('/demographics/subgroups/{subgroup}/pin', [AdminSettings::class, 'updateSubgroupPin'])->name('subgroups.pin');
    Route::put('/demographics/subgroups/{subgroup}/boundary', [AdminSettings::class, 'updateSubgroupBoundary'])->name('subgroups.boundary');
    Route::delete('/demographics/subgroups/{subgroup}/boundary', [AdminSettings::class, 'destroySubgroupBoundary'])->name('subgroups.boundary.destroy');

    Route::post('/categories', [SupplyController::class, 'storeCategory'])->name('categories.store');
    Route::put('/categories/{id}', [SupplyController::class, 'updateCategory'])->name('categories.update');
    Route::delete('/categories/{id}', [SupplyController::class, 'destroyCategory'])->name('categories.destroy');



    Route::get('/permissions', [AdminPermissionController::class, 'index'])->name('permissions.index');
    Route::put('/permissions/{user}', [AdminPermissionController::class, 'update'])->name('permissions.update');

    Route::patch('/users/{id}/unlock', [AdminUserManagementController::class, 'unlockAccount'])->name('users.unlock');
    Route::patch('/users/{id}/reset-password', [AdminUserManagementController::class, 'resetPassword'])->middleware('throttle:5,1')->name('users.reset-password');
});

/*
|--------------------------------------------------------------------------
| REFERRAL ROUTES & GENERAL HEALTH ACTIONS
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'password.changed'])->group(function () {
    Route::get('/referrals', [ReferralController::class, 'index'])->name('referrals.index');
    Route::get('/referrals/create', [ReferralController::class, 'create'])->name('referrals.create');
    Route::post('/referrals/store', [ReferralController::class, 'store'])->name('referrals.store');
    Route::get('/referrals/{referral}/download', [ReferralController::class, 'download'])->name('referrals.download');

    Route::post('/vaccination/store', [CitizenController::class, 'storeVaccinationRecord'])->name('vaccination.store');
    Route::get('/citizen-photo/{id}', [CitizenController::class, 'photo'])->whereNumber('id')->name('citizen.photo');
});

/*
|--------------------------------------------------------------------------
| SUPERADMIN ROUTES (Includes User Management)
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'role:superadmin', 'password.changed'])->prefix('superadmin')->name('superadmin.')->group(function () {
    Route::get('/dashboard', [SuperAdminController::class, 'index'])->name('dashboard');
    Route::get('/active-sessions-json', [SuperAdminController::class, 'getActiveSessionsData'])->name('sessions.json');

    Route::get('/users', fn () => app(AdminUserManagementController::class)->index(request()))->name('users');
    Route::get('/users/create', fn () => app(AdminUserManagementController::class)->create())->name('users.create');
    Route::get('/users/{id}', fn ($id) => app(AdminUserManagementController::class)->show($id))->name('users.view');
    Route::post('/users', fn () => app(AdminUserManagementController::class)->store(request()))->name('users.store');
    Route::put('/users/{id}', fn ($id) => app(AdminUserManagementController::class)->update(request(), $id))->name('users.update');
    Route::delete('/users/{id}', fn ($id) => app(AdminUserManagementController::class)->destroy($id))->name('users.delete');
    Route::patch('/users/{id}/restore', fn ($id) => app(AdminUserManagementController::class)->restore($id))->name('users.restore');

    Route::get('/user-analytics', [UserAnalyticsController::class, 'index']);
    Route::get('/website-performance', [WebsitePerformanceController::class, 'getPerformanceData']);

    // Renders the System Analytics view page
    Route::get('/system-analytics-page', function () {
        return view('superadmin.system-analytics');
    })->name('system.analytics.page');
    Route::get('/system-connections', [SystemConnectionsController::class, 'page'])->name('system.connections.page');
    Route::get('/system-connections/status', [SystemConnectionsController::class, 'status'])->name('system.connections.status');

    // JSON endpoint for the widgets
    Route::get('/system-analytics-data', [SystemAnalyticsController::class, 'index']);

    Route::get('/audit-logs', [AdminAuditLogController::class, 'index'])->name('audit-logs');

    Route::get('/system-settings', [SuperAdminController::class, 'systemSettings'])->name('system.settings');
    Route::put('/system-settings', [SuperAdminController::class, 'updateSystemSettings'])->name('system.settings.update');
    Route::get('/system-settings/backup', [SuperAdminController::class, 'downloadBackup'])->middleware(['throttle:3,1', 'password.confirm:password.confirm,300'])->name('system.settings.backup');

    Route::patch('/users/{id}/unlock', [AdminUserManagementController::class, 'unlockAccount'])->name('users.unlock');
    Route::patch('/users/{id}/reset-password', [AdminUserManagementController::class, 'resetPassword'])->middleware('throttle:5,1')->name('users.reset-password');
});


Route::middleware(['auth', 'feature.write:supplies', 'password.changed'])->group(function () {
    Route::delete('/supplies/catalog/{id}', [SupplyController::class, 'archiveItem'])->name('supplies.archive-item');
    Route::post('/supplies', [SupplyController::class, 'store']);
    Route::put('/supplies/{id}', [SupplyController::class, 'update']);
    Route::delete('/supplies/{id}', [SupplyController::class, 'destroy']);
});



// Routes that require authentication
Route::middleware(['auth'])->group(function () {
    Route::get('/confirm-password', [\App\Http\Controllers\ConfirmPasswordController::class, 'show'])->name('password.confirm');
    Route::post('/confirm-password', [\App\Http\Controllers\ConfirmPasswordController::class, 'store'])->middleware('throttle:5,1')->name('password.confirm.store');
    Route::get('/force-password-change', [ForcePasswordChangeController::class, 'show'])->name('password.force-change');
    Route::post('/force-password-change', [ForcePasswordChangeController::class, 'update'])->name('password.force-update');
    Route::get('/settings', [UserPreferenceController::class, 'edit'])->name('settings');
    Route::post('/settings/preferences', [UserPreferenceController::class, 'update'])->name('user.preferences.update');
    Route::put('/settings/preferences', [UserPreferenceController::class, 'update'])->name('user.preferences.update');
    Route::put('/settings/password', [UserPreferenceController::class, 'updatePassword'])->name('user.password.update');
    Route::get('/push-subscriptions', [PushSubscriptionController::class, 'index'])->name('push-subscriptions.index');
    Route::post('/push-subscriptions', [PushSubscriptionController::class, 'store'])->name('push-subscriptions.store');
    Route::delete('/push-subscriptions', [PushSubscriptionController::class, 'destroy'])->name('push-subscriptions.destroy');
    Route::delete('/push-subscriptions/{subscriptionId}', [PushSubscriptionController::class, 'revoke'])->whereNumber('subscriptionId')->name('push-subscriptions.revoke');
});

// Standard signed email-verification flow for authenticated accounts.
Route::middleware(['auth'])->group(function () {
    Route::get('/email/verify/{id}/{hash}', function (\Illuminate\Foundation\Auth\EmailVerificationRequest $request) {
        $request->fulfill();
        return redirect()->route(auth()->user()->isCitizen() ? 'citizen.settings' : 'settings')
            ->with('success', 'Your email address has been verified.');
    })->middleware(['signed', 'throttle:6,1'])->name('verification.verify');

    Route::post('/email/verification-notification', function (\Illuminate\Http\Request $request) {
        if ($request->user()->hasVerifiedEmail()) {
            return back()->with('success', 'Your email address is already verified.');
        }
        if (! filter_var($request->user()->email, FILTER_VALIDATE_EMAIL)) {
            return back()->with('error', 'Please ask an Administrator to add a valid email address to your account.');
        }
        try {
            $request->user()->sendEmailVerificationNotification();
        } catch (\Throwable $exception) {
            report($exception);
            return back()->with('error', 'The verification email could not be sent. Please try again later or contact an Administrator.');
        }
        return back()->with('success', 'A verification link has been sent to your email address.');
    })->middleware('throttle:6,1')->name('verification.send');
});
