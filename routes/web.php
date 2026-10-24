<?php

use App\Http\Controllers\CampaignController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\ConversationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\ActiveAccount;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');
Route::view('/aviso-de-privacidad', 'privacy')->name('privacy');
Route::redirect('/privacidad.html', '/aviso-de-privacidad');
Route::redirect('/login.html', '/login');
Route::redirect('/index.html', '/');
Route::middleware('guest')->group(function () {
    Route::get('/login', [SessionController::class, 'create'])->name('login');
    Route::post('/login', [SessionController::class, 'store'])->name('login.store');
});
Route::post('/logout', [SessionController::class, 'destroy'])->middleware('auth')->name('logout');
Route::middleware(['auth', ActiveAccount::class])->prefix('marketing')->name('marketing.')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::resource('companies', CompanyController::class)->except(['show', 'destroy']);
    Route::patch('companies/{company}/status', [CompanyController::class, 'toggle'])->name('companies.toggle');
    Route::patch('companies/{company}/favorite', [CompanyController::class, 'favorite'])->name('companies.favorite');
    Route::resource('campaigns', CampaignController::class)->except(['show', 'destroy']);
    Route::patch('campaigns/{campaign}/status', [CampaignController::class, 'toggle'])->name('campaigns.toggle');
    Route::resource('leads', LeadController::class)->except(['destroy']);
    Route::get('conversations', [ConversationController::class, 'index'])->name('conversations');
    Route::get('reports', [ReportController::class, 'index'])->name('reports');
    Route::get('reports/export', [ReportController::class, 'export'])->name('reports.export');
    Route::resource('users', UserController::class)->except(['show', 'destroy']);
    Route::get('settings', [SettingsController::class, 'index'])->name('settings');
    Route::patch('settings', [SettingsController::class, 'update'])->name('settings.update');
    Route::post('companies/{company}/channels/{channel}', [SettingsController::class, 'channel'])->name('channels.update');
    Route::post('campaign-channels',[SettingsController::class, 'link'])->name('channels.link');
});
