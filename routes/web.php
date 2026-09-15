<?php

declare(strict_types=1);

use App\Http\Controllers\Account\ProfileController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Invitations\InvitationAcceptanceController;
use App\Http\Controllers\Localization\GuestLocaleController;
use App\Http\Controllers\Settings\AuditLogController;
use App\Http\Controllers\Settings\CompanySettingsController;
use App\Http\Controllers\Settings\InvitationController;
use App\Http\Controllers\Settings\MemberController;
use App\Http\Controllers\Settings\RoleController;
use App\Http\Controllers\Tenancy\SwitchCompanyController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::get('/locale/{locale}', GuestLocaleController::class)->name('locale.switch');

// Emailed invitation links: the ULID plus a secret token; throttled against token guessing.
Route::middleware(['throttle:20,1'])->group(function (): void {
    Route::get('/invitations/{invitation}', [InvitationAcceptanceController::class, 'show'])->name('invitations.show');
    Route::post('/invitations/{invitation}/register', [InvitationAcceptanceController::class, 'register'])->middleware('guest')->name('invitations.register');
    Route::post('/invitations/{invitation}/accept', [InvitationAcceptanceController::class, 'accept'])->middleware('auth')->name('invitations.accept');
});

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
            Route::get('members', [MemberController::class, 'index'])->name('members.index');
            Route::get('members/invite', [InvitationController::class, 'create'])->name('invitations.create');
            Route::post('members/invite', [InvitationController::class, 'store'])->middleware('throttle:30,1')->name('invitations.store');
            Route::delete('invitations/{invitation}', [InvitationController::class, 'destroy'])->name('invitations.destroy');
            Route::get('members/{member}', [MemberController::class, 'edit'])->name('members.edit');
            Route::put('members/{member}/roles', [MemberController::class, 'updateRoles'])->name('members.roles.update');
            Route::post('members/{member}/suspend', [MemberController::class, 'suspend'])->name('members.suspend');
            Route::post('members/{member}/reactivate', [MemberController::class, 'reactivate'])->name('members.reactivate');
            Route::get('audit', [AuditLogController::class, 'index'])->name('audit.index');
            Route::post('audit/verify', [AuditLogController::class, 'verify'])->middleware('throttle:6,1')->name('audit.verify');
        });
    });
});
