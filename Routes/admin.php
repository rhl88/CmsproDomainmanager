<?php

use App\Apps\CmsproDomainmanager\Controllers\Admin\DomainController;
use App\Apps\CmsproDomainmanager\Controllers\Admin\SubdomainController;
use App\Apps\CmsproDomainmanager\Controllers\Admin\BlacklistController;
use App\Apps\CmsproDomainmanager\Controllers\Admin\PriceRuleController;
use App\Apps\CmsproDomainmanager\Controllers\Admin\SettingsController;
use App\Apps\CmsproDomainmanager\Controllers\Admin\WordLibraryController;
use Illuminate\Support\Facades\Route;

Route::get('/', [DomainController::class, 'index']);
Route::get('/create', [DomainController::class, 'create']);
Route::get('/{id}/edit', [DomainController::class, 'edit']);

Route::get('/subdomains', [SubdomainController::class, 'index']);
Route::get('/subdomains/{id}', [SubdomainController::class, 'show']);

Route::get('/blacklist', [BlacklistController::class, 'index']);
Route::get('/blacklist/create', [BlacklistController::class, 'create']);
Route::get('/blacklist/{id}/edit', [BlacklistController::class, 'edit']);

Route::get('/price-rules', [PriceRuleController::class, 'index']);
Route::get('/price-rules/create', [PriceRuleController::class, 'create']);
Route::get('/price-rules/{id}/edit', [PriceRuleController::class, 'edit']);

Route::get('/settings', [SettingsController::class, 'index']);

Route::get('/word-library', [WordLibraryController::class, 'index']);
