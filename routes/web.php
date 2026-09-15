<?php

declare(strict_types=1);

use App\Http\Controllers\Account\ProfileController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Localization\GuestLocaleController;
use App\Http\Controllers\Settings\AuditLogController;
use App\Http\Controllers\Settings\CompanySettingsController;
use App\Http\Controllers\Settings\RoleController;
use App\Http\Controllers\Tenancy\SwitchCompanyController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::get('/locale/{locale}', GuestLocaleController::class)->name('locale.switch');

Route::middleware(['auth'])->group(function (): void {
    Route::view('/no-company-access', 'tenancy.no-access')->name('tenancy.no-access');

    Route::middleware(['verified', 'tenant'])->group(function (): void {
        Route::get('/dashboard', DashboardController::class)->name('dashboard');
        Route::post('/companies/switch', SwitchCompanyController::class)->name('companies.switch');
        Route::get('/settings/profile', ProfileController::class)->name('account.profile');

        Route::prefix('settings')->name('settings.')->group(function (): void {
            Route::get('company', [CompanySettingsController::class, 'edit'])->name('company.edit');
            Route::put('company', [CompanySettingsController::class, 'update'])->name('company.update');
            Route::resource('roles', RoleController::class);
            Route::get('audit', [AuditLogController::class, 'index'])->name('audit.index');
            Route::post('audit/verify', [AuditLogController::class, 'verify'])->middleware('throttle:6,1')->name('audit.verify');
        });
    });
});
