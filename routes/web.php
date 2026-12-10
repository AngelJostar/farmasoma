<?php

use App\Http\Controllers\CampaignController;
use App\Http\Controllers\CampaignResourceController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\ConversationController;
use App\Http\Controllers\ConversationAiController;
use App\Http\Controllers\ConversationReplyController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FacebookChannelController;
use App\Http\Controllers\InstagramChannelController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\ActiveAccount;
use Illuminate\Support\Facades\Route;

require __DIR__.'/sas.php';

Route::view('/', 'home')->name('home');
Route::view('/aviso-de-privacidad', 'privacy')->name('privacy');
Route::redirect('/privacidad.html', '/aviso-de-privacidad');
Route::redirect('/login.html', '/?login=1');
Route::redirect('/index.html', '/');
Route::middleware('guest')->group(function () {
    Route::get('/login', [SessionController::class, 'create'])->name('login');
    Route::post('/', [SessionController::class, 'store'])->name('login.store');
});
Route::post('/logout', [SessionController::class, 'destroy'])->middleware('auth')->name('logout');
Route::middleware(['auth', ActiveAccount::class, \App\Http\Middleware\MarketingAccess::class])->prefix('marketing')->name('marketing.')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::resource('companies', CompanyController::class)->except(['show', 'destroy']);
    Route::patch('companies/{company}/status', [CompanyController::class, 'toggle'])->name('companies.toggle');
    Route::patch('companies/{company}/favorite', [CompanyController::class, 'favorite'])->name('companies.favorite');
    Route::get('campaigns/history', [CampaignController::class, 'history'])->name('campaigns.history');
    Route::patch('campaigns/{campaign}/finish', [CampaignController::class, 'finish'])->name('campaigns.finish');
    Route::resource('campaigns', CampaignController::class)->except(['show', 'destroy']);
    Route::patch('campaigns/{campaign}/status', [CampaignController::class, 'toggle'])->name('campaigns.toggle');
    Route::get('campaigns/{campaign}/resources', [CampaignResourceController::class, 'index'])->name('campaigns.resources.index');
    Route::post('campaigns/{campaign}/resources', [CampaignResourceController::class, 'store'])->middleware('throttle:20,1')->name('campaigns.resources.store');
    Route::patch('campaigns/{campaign}/resources/{resource}', [CampaignResourceController::class, 'update'])->name('campaigns.resources.update');
    Route::delete('campaigns/{campaign}/resources/{resource}', [CampaignResourceController::class, 'destroy'])->name('campaigns.resources.destroy');
    Route::patch('campaigns/{campaign}/resources/{resource}/restore', [CampaignResourceController::class, 'restore'])->withTrashed()->name('campaigns.resources.restore');
    Route::get('campaigns/{campaign}/resources/{resource}/download', [CampaignResourceController::class, 'download'])->name('campaigns.resources.download');
    Route::resource('leads', LeadController::class)->except(['destroy']);
    Route::get('conversations', [ConversationController::class, 'index'])->name('conversations');
    Route::patch('companies/{company}/agent', [ConversationAiController::class, 'updateCompany'])->name('companies.agent.update');
    Route::patch('campaigns/{campaign}/agent', [ConversationAiController::class, 'update'])->name('campaigns.agent.update');
    Route::post('conversations/{conversation}/ai-draft', [ConversationAiController::class, 'draft'])->middleware('throttle:10,1')->name('conversations.ai-draft');
    Route::patch('conversations/{conversation}/agent', [ConversationAiController::class, 'control'])->name('conversations.agent');
    Route::post('conversations/{conversation}/reply', [ConversationReplyController::class, 'store'])->middleware('throttle:20,1')->name('conversations.reply');
    Route::get('reports', [ReportController::class, 'index'])->name('reports');
    Route::get('reports/export', [ReportController::class, 'export'])->name('reports.export');
    Route::resource('users', UserController::class)->except(['show', 'destroy']);
    Route::get('settings', [SettingsController::class, 'index'])->name('settings');
    Route::patch('settings', [SettingsController::class, 'update'])->name('settings.update');
    Route::post('companies/{company}/channels/{channel}', [SettingsController::class, 'channel'])->name('channels.update');
    Route::get('companies/{company}/facebook', [FacebookChannelController::class, 'show'])->name('facebook.show');
    Route::post('companies/{company}/facebook/connection', [FacebookChannelController::class, 'connect'])->middleware('throttle:10,1')->name('facebook.connect');
    Route::post('companies/{company}/facebook/verify', [FacebookChannelController::class, 'verify'])->middleware('throttle:10,1')->name('facebook.verify');
    Route::post('companies/{company}/facebook/drafts', [FacebookChannelController::class, 'draft'])->middleware('throttle:20,1')->name('facebook.draft');
    Route::post('companies/{company}/facebook/publications/{publication}/publish', [FacebookChannelController::class, 'publish'])->middleware('throttle:10,1')->name('facebook.publish');
    Route::get('companies/{company}/instagram', [InstagramChannelController::class, 'show'])->name('instagram.show');
    Route::post('companies/{company}/instagram/connection', [InstagramChannelController::class, 'connect'])->middleware('throttle:10,1')->name('instagram.connect');
    Route::post('companies/{company}/instagram/verify', [InstagramChannelController::class, 'verify'])->middleware('throttle:10,1')->name('instagram.verify');
    Route::post('campaign-channels', [SettingsController::class, 'link'])->name('channels.link');
});
