<?php

use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\AuditFlagController;
use App\Http\Controllers\BuildingRemovalController;
use App\Http\Controllers\BulkImportController;
use App\Http\Controllers\CombinedImportController;
use App\Http\Controllers\CullController;
use App\Http\Controllers\DailyEntryController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EggProductionController;
use App\Http\Controllers\BuildingDashboardController;
use App\Http\Controllers\EggSaleController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\LivestockController;
use App\Http\Controllers\OfflineController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\SocialiteController;
use App\Http\Controllers\SyncConflictController;

// Route::redirect (not a Closure) so this stays route:cache-safe (Fix 1, 3K).
Route::redirect('/', '/dashboard');

// PWA offline fallback — must render with zero DB access and zero auth
// dependency, since it may be the only page a client can reach with no
// network and no live session (see public/sw.js's navigation handler).
Route::get('/offline', [OfflineController::class, 'index'])->name('offline');

// Shown to people who signed up (Google or /register) and await admin approval.
Route::view('/pending-approval', 'auth.pending-approval')->name('pending-approval');

// Fresh CSRF token for offline background sync replay
Route::get('/api/csrf-token', [SyncConflictController::class, 'csrfToken'])
    ->middleware(['web', 'auth']);

Route::post('/api/sync-conflict', [SyncConflictController::class, 'store'])
    ->middleware(['web', 'auth'])
    ->name('api.sync-conflict');
    
Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::get('/dashboard/ai-insight', [DashboardController::class, 'aiInsight'])
    ->middleware(['auth', 'verified'])
    ->name('dashboard.ai-insight');

Route::middleware('auth')->group(function () {
    // Profile
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Egg Production
    Route::get('/production', [EggProductionController::class, 'index'])->name('productions.index');
    Route::post('/production', [EggProductionController::class, 'store'])->name('productions.store');
    Route::get('/production/search', [EggProductionController::class, 'search'])->name('productions.search');
    Route::get('/production/{production}/edit', [EggProductionController::class, 'edit'])->name('productions.edit');
    Route::patch('/production/{production}', [EggProductionController::class, 'update'])->name('productions.update');
    Route::delete('/production/{production}', [EggProductionController::class, 'destroy'])->name('productions.destroy');
    Route::delete('/production/buildings/{buildingDaily}', [EggProductionController::class, 'destroyBuildingRow'])->name('productions.buildings.destroy');

    // Egg Sales
    Route::get('/sales', [EggSaleController::class, 'index'])->name('sales.index');
    Route::post('/sales', [EggSaleController::class, 'store'])->name('sales.store');
    Route::get('/sales/{sale}/edit', [EggSaleController::class, 'edit'])->name('sales.edit');
    Route::patch('/sales/{sale}', [EggSaleController::class, 'update'])->name('sales.update');
    Route::delete('/sales/{sale}', [EggSaleController::class, 'destroy'])->name('sales.destroy');

    // Cull Chickens
    Route::get('/cull', [CullController::class, 'index'])->name('cull.index');
    Route::post('/cull', [CullController::class, 'store'])->name('cull.store');
    Route::delete('/cull/{cullRecord}', [CullController::class, 'destroy'])->name('cull.destroy');

    // Daily data entry (building_daily / egg_grading_daily) — one form, one date, all buildings
    Route::get('/daily-entry', [DailyEntryController::class, 'index'])->name('daily-entry.index');
    Route::post('/daily-entry', [DailyEntryController::class, 'store'])->name('daily-entry.store');

    // The standalone imports page was retired; the buttons now live on Daily Entry.
    Route::redirect('/imports', '/daily-entry')->name('imports.index');

    // Expenses (feed kg, medicine, vaccines, restocking, electricity, manpower — farm-wide or per-building)
    Route::get('/expenses', [ExpenseController::class, 'index'])->name('expenses.index');
    Route::post('/expenses', [ExpenseController::class, 'store'])->name('expenses.store');
    Route::get('/expenses/summary', [ExpenseController::class, 'summary'])->name('expenses.summary');
    Route::get('/expenses/{expense}/edit', [ExpenseController::class, 'edit'])->name('expenses.edit');
    Route::patch('/expenses/{expense}', [ExpenseController::class, 'update'])->name('expenses.update');
    Route::delete('/expenses/{expense}', [ExpenseController::class, 'destroy'])->name('expenses.destroy');

    // Flock Records (hen batches only — cattle tracking removed, out of this system's scope)
    Route::get('/flock-records', [LivestockController::class, 'index'])->name('flock-records.index');
    // Changing buildings/flocks is admin + manager only (same as adding or
    // removing a building); staff can view Flock Records.
    Route::middleware('role:admin,manager')->group(function () {
        Route::post('/flock-records/hens', [LivestockController::class, 'storeHen'])->name('flock-records.hens.store');
        Route::patch('/flock-records/hens/{henBatch}', [LivestockController::class, 'updateHen'])->name('flock-records.hens.update');
        Route::delete('/flock-records/hens/{henBatch}', [LivestockController::class, 'destroyHen'])->name('flock-records.hens.destroy');
    });

    // Historical CSV imports — the only way to load past-dated data, so
    // admin + manager only (S16: staff record today's entries only).
    Route::middleware('role:admin,manager')->group(function () {
        Route::get('/production/import/template', [EggProductionController::class, 'downloadTemplate'])->name('productions.import.template');
        Route::post('/production/import/historical', [EggProductionController::class, 'importHistorical'])->name('productions.import.historical');
        Route::get('/production/import/errors/{token}', [EggProductionController::class, 'downloadImportErrors'])->name('productions.import.errors');
        Route::get('/sales/import/template', [EggSaleController::class, 'downloadSalesTemplate'])->name('sales.import.template');
        Route::post('/sales/import', [EggSaleController::class, 'importSales'])->name('sales.import');
        Route::get('/sales/import/errors/{token}', [EggSaleController::class, 'downloadSalesImportErrors'])->name('sales.import.errors');
        Route::get('/imports/building-daily/template', [BulkImportController::class, 'buildingDailyTemplate'])->name('imports.building-daily.template');
        Route::post('/imports/building-daily', [BulkImportController::class, 'importBuildingDaily'])->name('imports.building-daily.import');
        Route::get('/imports/egg-grading/template', [BulkImportController::class, 'eggGradingTemplate'])->name('imports.egg-grading.template');
        Route::post('/imports/egg-grading', [BulkImportController::class, 'importEggGrading'])->name('imports.egg-grading.import');
        Route::get('/imports/errors/{token}', [BulkImportController::class, 'downloadImportErrors'])->name('imports.errors');
        // S20: one panel, choose Production and/or Sales
        Route::post('/imports/combined', [CombinedImportController::class, 'store'])->name('imports.combined');
    });
    // Record approval queue (admin + manager, Phase 3 item 1)
    Route::middleware('role:admin,manager')->group(function () {
        Route::get('/approvals', [ApprovalController::class, 'index'])->name('approvals.index');
        Route::patch('/approvals/approve-all', [ApprovalController::class, 'approveAll'])->name('approvals.approve-all');
        Route::patch('/approvals/grading-batch/approve', [ApprovalController::class, 'approveGradingBatch'])->name('approvals.grading-batch.approve');
        Route::patch('/approvals/grading-batch/reject', [ApprovalController::class, 'rejectGradingBatch'])->name('approvals.grading-batch.reject');
        Route::patch('/approvals/{type}/{id}/approve', [ApprovalController::class, 'approve'])->whereNumber('id')->name('approvals.approve');
        Route::patch('/approvals/{type}/{id}/reject', [ApprovalController::class, 'reject'])->whereNumber('id')->name('approvals.reject');
    });

    // Resolve a flagged audit entry, e.g. sold > produced (admin + manager, Phase 3 item 3)
    Route::middleware('role:admin,manager')->group(function () {
        Route::patch('/audit-flags/{auditLog}/resolve', [AuditFlagController::class, 'resolve'])->name('audit-flags.resolve');
    });

    // Anomaly alert actions (admin + manager)
    Route::middleware('role:admin,manager')->group(function () {
        Route::patch('/alerts/{alert}/reviewed', [DashboardController::class, 'markReviewed'])->name('alerts.reviewed');
        Route::patch('/alerts/{alert}/resolved', [DashboardController::class, 'markResolved'])->name('alerts.resolved');
    });

    // Per-Building performance — merged into the main dashboard (3J). This
    // route is a compat redirect for old bookmarks/links, not a page anymore.
    Route::middleware('role:admin,manager')->group(function () {
        Route::get('/investment', [BuildingDashboardController::class, 'index'])->name('investment.index');
        Route::get('/dashboard/buildings/{building}/detail', [BuildingDashboardController::class, 'detail'])->name('dashboard.buildings.detail');
        // Remove (end, or delete if it has no records) a building from the dashboard (Phase 3 item 9)
        Route::post('/dashboard/buildings/{henBatch}/remove', [BuildingRemovalController::class, 'remove'])->name('dashboard.buildings.remove');
    });

    // Reports (admin + manager only)
    Route::middleware('role:admin,manager')->group(function () {
        Route::get('/reports', [ReportsController::class, 'index'])->name('reports.index');
        Route::get('/reports/export/pdf', [ReportsController::class, 'exportPdf'])->name('reports.export.pdf');
        Route::get('/reports/export/csv', [ReportsController::class, 'exportCsv'])->name('reports.export.csv');
        Route::get('/reports/export/excel', [ReportsController::class, 'exportExcel'])->name('reports.export.excel');
        Route::get('/reports/export/batch/pdf', [ReportsController::class, 'exportBatchPdf'])->name('reports.export.batch.pdf');
        Route::get('/reports/export/batch/csv', [ReportsController::class, 'exportBatchCsv'])->name('reports.export.batch.csv');
        Route::get('/reports/export/batch/excel', [ReportsController::class, 'exportBatchExcel'])->name('reports.export.batch.excel');
        Route::get('/reports/export/audit/pdf', [ReportsController::class, 'exportAuditPdf'])->name('reports.export.audit.pdf');
        Route::get('/reports/export/audit/csv', [ReportsController::class, 'exportAuditCsv'])->name('reports.export.audit.csv');
        Route::get('/reports/export/audit/excel', [ReportsController::class, 'exportAuditExcel'])->name('reports.export.audit.excel');
        Route::get('/reports/export/sales/pdf', [ReportsController::class, 'exportSalesPdf'])->name('reports.export.sales.pdf');
        Route::get('/reports/export/sales/csv', [ReportsController::class, 'exportSalesCsv'])->name('reports.export.sales.csv');
        Route::get('/reports/export/sales/excel', [ReportsController::class, 'exportSalesExcel'])->name('reports.export.sales.excel');
    });

    // Users — admin manages everyone; a manager manages staff accounts only
    // (Phase 3 item 6, enforced by UserPolicy in the controller).
    Route::middleware('role:admin,manager')->group(function () {
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::patch('/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::patch('/users/{user}/deactivate', [UserController::class, 'deactivate'])->name('users.deactivate');
        Route::patch('/users/{user}/reactivate', [UserController::class, 'reactivate'])->name('users.reactivate');
    });
    Route::middleware('role:admin')->group(function () {
        Route::post('/users/{user}/approve', [UserController::class, 'approve'])->name('users.approve');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
    });

    // Add a building from the UI (admin + manager, S17)
    Route::middleware('role:admin,manager')->group(function () {
        Route::post('/flock-records/buildings', [LivestockController::class, 'storeBuilding'])->name('flock-records.buildings.store');
    });

    // Reopen a building marked culled by mistake (admin only, S3)
    Route::middleware('role:admin')->group(function () {
        Route::patch('/flock-records/hens/{henBatch}/reopen', [LivestockController::class, 'reopenHen'])->name('flock-records.hens.reopen');
    });

    // Settings — editable expense-estimate defaults (admin only)
    Route::middleware('role:admin')->group(function () {
        Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
        Route::patch('/settings', [SettingsController::class, 'update'])->name('settings.update');
        Route::patch('/settings/thresholds', [SettingsController::class, 'updateThresholds'])->name('settings.thresholds.update');
    });
});

// Google OAuth Routes (must be outside auth middleware — used by unauthenticated users)
Route::get('/auth/google', [SocialiteController::class, 'redirectToGoogle'])->name('auth.google');
Route::get('/auth/google/callback', [SocialiteController::class, 'handleGoogleCallback'])->name('auth.google.callback');

require __DIR__.'/auth.php';
