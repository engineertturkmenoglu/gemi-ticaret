<?php

declare(strict_types=1);

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Tenancy\SwitchCompanyController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::middleware(['auth'])->group(function (): void {
    Route::view('/no-company-access', 'tenancy.no-access')->name('tenancy.no-access');

    Route::middleware(['tenant'])->group(function (): void {
        Route::get('/dashboard', DashboardController::class)->name('dashboard');
        Route::post('/companies/{company}/switch', SwitchCompanyController::class)->name('companies.switch');
    });
});
