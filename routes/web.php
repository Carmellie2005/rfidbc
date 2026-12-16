<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\System\AuditLogController;
use App\Http\Controllers\System\CheckpointController;
use App\Http\Controllers\System\DashboardController;
use App\Http\Controllers\System\GuardController;
use App\Http\Controllers\System\GuardEvidenceController;
use App\Http\Controllers\System\GuardPatrolController;
use App\Http\Controllers\System\GuardTutorialController;
use App\Http\Controllers\System\IncidentReportController;
use App\Http\Controllers\System\NotificationController;
use App\Http\Controllers\System\NotificationReadController;
use App\Http\Controllers\System\PatrolLogController;
use App\Http\Controllers\System\PushSubscriptionController;
use App\Http\Controllers\System\ReaderStatusController;
use App\Http\Controllers\System\ReportController;
use App\Http\Controllers\System\RfidEnrollmentController;
use App\Http\Controllers\System\ScanIssueController;
use App\Http\Controllers\System\ShiftReportController;
use App\Http\Controllers\System\SosAlertController;
use App\Http\Controllers\System\StorageMonitorController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::get('/', function () {
    if (! auth()->check()) {
        return view('welcome');
    }

    return auth()->user()->role === 'guard'
        ? redirect()->route('patrol.scan')
        : redirect()->route('dashboard');
});

Route::middleware(['auth', 'active.guard'])->group(function () {
    Route::get('/csrf-token', fn () => response()->json([
        'token' => csrf_token(),
    ]))->name('csrf.refresh');
    Route::post('/presence/heartbeat', fn () => response()->noContent())->name('presence.heartbeat');

    Route::post('/sos', [SosAlertController::class, 'store'])->name('sos.store');
    Route::get('/sos/status', [SosAlertController::class, 'status'])->name('sos.status');
    Route::post('/sos/{alert}/details', [SosAlertController::class, 'details'])->name('sos.details');

    Route::get('/patrol/scan', [GuardPatrolController::class, 'create'])->name('patrol.scan');
    Route::get('/patrol/evidence', [GuardEvidenceController::class, 'index'])->name('patrol.evidence');
    Route::get('/guard/quick-help', function () {
        abort_unless(auth()->user()?->role === 'guard', 403);

        return view('system.guard.quick-help');
    })->name('guard.quick-help');
    Route::get('/patrol/pending-scan', [GuardPatrolController::class, 'pendingScan'])->name('patrol.pending-scan');
    Route::get('/patrol/offline/session', [GuardPatrolController::class, 'syncSession'])->name('patrol.offline.session');
    Route::post('/patrol/offline/prepare', [GuardPatrolController::class, 'prepareSync'])->name('patrol.offline.prepare');
    Route::post('/patrol/offline/sync', [GuardPatrolController::class, 'sync'])->name('patrol.offline.sync');
    Route::post('/patrol/scan', [GuardPatrolController::class, 'store'])->name('patrol.store');
    Route::post('/patrol/scan/cancel', [GuardPatrolController::class, 'cancel'])->name('patrol.cancel');
    Route::get('/patrol/incident-evidence', [GuardPatrolController::class, 'incidentEvidence'])->name('patrol.incident-evidence.index');
    Route::post('/patrol/incident-evidence', [GuardPatrolController::class, 'storeIncidentEvidence'])->name('patrol.incident-evidence.store');
    Route::get('/patrol/incident-evidence/{incidentEvidence}/image', [GuardPatrolController::class, 'incidentEvidenceImage'])->name('patrol.incident-evidence.image');
    Route::delete('/patrol/incident-evidence/{incidentEvidence}', [GuardPatrolController::class, 'destroyIncidentEvidence'])->name('patrol.incident-evidence.destroy');
    Route::post('/guard/tutorial/complete', [GuardTutorialController::class, 'complete'])->name('guard.tutorial.complete');
    Route::get('/incidents/{incidentReport}/images/{incidentReportImage}', [IncidentReportController::class, 'image'])->name('incidents.images.show');
    Route::get('/patrol-logs/export', [PatrolLogController::class, 'exportMonthly'])->name('patrol-logs.export');
    Route::get('/patrol-logs/{patrolLog}/pdf', [PatrolLogController::class, 'downloadPdf'])->name('patrol-logs.pdf');
    Route::get('/patrol-logs/{patrolLog}/area-selfie', [PatrolLogController::class, 'areaSelfie'])->name('patrol-logs.area-selfie.show');
    Route::get('/patrol-logs/{patrolLog}/proof-photos/{checklistProofPhoto}', [PatrolLogController::class, 'proofPhoto'])->name('patrol-logs.proof-photos.show');
    Route::get('/patrol-logs', [PatrolLogController::class, 'index'])->name('patrol-logs.index');
    Route::get('/incidents/{incidentReport}/pdf', [IncidentReportController::class, 'downloadPdf'])->name('incidents.pdf');
    Route::get('/my-incidents/{incidentReport}/edit', [IncidentReportController::class, 'editForGuard'])->name('guard.incidents.edit');
    Route::patch('/my-incidents/{incidentReport}', [IncidentReportController::class, 'updateForGuard'])->name('guard.incidents.update');
    Route::get('/notifications', NotificationController::class)->name('notifications.index');
    Route::post('/notifications/read', [NotificationReadController::class, 'store'])->name('notifications.read');
    Route::post('/notifications/read-all', [NotificationReadController::class, 'storeAll'])->name('notifications.read-all');

    Route::middleware('supervisor')->group(function () {
        Route::get('/sos', [SosAlertController::class, 'index'])->name('sos.index');
        Route::get('/sos/active', [SosAlertController::class, 'active'])->name('sos.active');
        Route::post('/sos/{alert}/acknowledge', [SosAlertController::class, 'acknowledge'])->name('sos.acknowledge');
        Route::post('/sos/{alert}/resolve', [SosAlertController::class, 'resolve'])->name('sos.resolve');
        Route::get('/dashboard', DashboardController::class)->middleware('verified')->name('dashboard');
        Route::get('/guards/rfid-enrollment/latest', [RfidEnrollmentController::class, 'latest'])->name('guards.rfid-enrollment.latest');
        Route::get('/guards/{guard}/records', [GuardController::class, 'records'])->name('guards.records');
        Route::put('/guards/{guard}/password', [GuardController::class, 'resetPassword'])->name('guards.password.reset');
        Route::resource('guards', GuardController::class)->except(['show']);
        Route::resource('checkpoints', CheckpointController::class)->except(['show']);
        Route::get('/incidents/create', [IncidentReportController::class, 'createForSupervisor'])->name('incidents.create');
        Route::get('/incidents/critical', [IncidentReportController::class, 'critical'])->name('incidents.critical');
        Route::patch('/incidents/{incidentReport}/acknowledge', [IncidentReportController::class, 'acknowledge'])->name('incidents.acknowledge');
        Route::post('/incidents', [IncidentReportController::class, 'storeForSupervisor'])->name('incidents.store');
        Route::get('/incidents/export', [IncidentReportController::class, 'exportMonthly'])->name('incidents.export');
        Route::get('/incidents', [IncidentReportController::class, 'index'])->name('incidents.index');
        Route::patch('/incidents/{incidentReport}', [IncidentReportController::class, 'update'])->name('incidents.update');
        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::prefix('reports/turnover')->name('reports.turnover.')->controller(ShiftReportController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{report}', 'show')->name('show');
            Route::get('/{report}/pdf', 'pdf')->name('pdf');
            Route::post('/{report}/remarks', 'remarks')->name('remarks');
            Route::post('/{report}/approve', 'approve')->name('approve');
        });
        Route::get('/reader-status', [ReaderStatusController::class, 'index'])->name('readers.index');
        Route::get('/storage-monitor', [StorageMonitorController::class, 'index'])->name('storage-monitor.index');
        Route::get('/storage-monitor/inventory', [StorageMonitorController::class, 'downloadInventory'])->name('storage-monitor.inventory');
        Route::get('/storage-monitor/media-backup', [StorageMonitorController::class, 'downloadMediaBackup'])->name('storage-monitor.media-backup');
        Route::get('/scan-issues', [ScanIssueController::class, 'index'])->name('scan-issues.index');
        Route::post('/push-subscriptions', [PushSubscriptionController::class, 'store'])->name('push-subscriptions.store');
        Route::delete('/push-subscriptions', [PushSubscriptionController::class, 'destroy'])->name('push-subscriptions.destroy');
        Route::get('/audit-trail/pdf', [AuditLogController::class, 'downloadPdf'])->name('audit-logs.pdf');
        Route::get('/audit-trail', [AuditLogController::class, 'index'])->name('audit-logs.index');
    });

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
