<?php

use App\Apps\CmsproDomainmanager\Controllers\AdminApi\DomainApiController;
use App\Apps\CmsproDomainmanager\Controllers\AdminApi\SubdomainApiController;
use App\Apps\CmsproDomainmanager\Controllers\AdminApi\SubdomainTokenApiController;
use App\Apps\CmsproDomainmanager\Controllers\AdminApi\BlacklistApiController;
use App\Apps\CmsproDomainmanager\Controllers\AdminApi\PriceRuleApiController;
use App\Apps\CmsproDomainmanager\Controllers\AdminApi\SettingsApiController;
use App\Apps\CmsproDomainmanager\Controllers\AdminApi\WordLibraryApiController;
use Illuminate\Support\Facades\Route;

// 主域名
Route::get('/domains', [DomainApiController::class, 'index']);
Route::post('/domains', [DomainApiController::class, 'store']);
Route::get('/domains/{id}', [DomainApiController::class, 'show']);
Route::put('/domains/{id}', [DomainApiController::class, 'update']);
Route::patch('/domains/{id}/remark', [DomainApiController::class, 'updateRemark']);
Route::delete('/domains/{id}', [DomainApiController::class, 'destroy']);
Route::post('/domains/{id}/verify-dns', [DomainApiController::class, 'verifyDns']);
Route::post('/domains/{id}/sync-to-provider', [DomainApiController::class, 'syncToProvider']);

// 子域名
Route::get('/subdomains', [SubdomainApiController::class, 'index']);
Route::post('/subdomains/sync-unsynced', [SubdomainApiController::class, 'syncUnsynced']);
Route::get('/subdomains/{id}', [SubdomainApiController::class, 'show']);
Route::put('/subdomains/{id}/status', [SubdomainApiController::class, 'updateStatus']);
Route::post('/subdomains/{id}/recycle', [SubdomainApiController::class, 'recycle']);
Route::post('/subdomains/{id}/sync', [SubdomainApiController::class, 'syncSubdomain']);
Route::delete('/subdomains/{id}', [SubdomainApiController::class, 'destroy']);
Route::put('/subdomains/{id}/toggle-dns', [SubdomainApiController::class, 'toggleDnsStatus']);
Route::post('/subdomains/{id}/sync-dns-status', [SubdomainApiController::class, 'syncDnsStatus']);

// API Token（受限令牌，仅 deSEC）
Route::get('/subdomains/{id}/api-token', [SubdomainTokenApiController::class, 'show']);
Route::post('/subdomains/{id}/api-token/reset', [SubdomainTokenApiController::class, 'reset']);
Route::delete('/subdomains/{id}/api-token', [SubdomainTokenApiController::class, 'destroy']);

// 黑名单
Route::get('/blacklist', [BlacklistApiController::class, 'index']);
Route::post('/blacklist', [BlacklistApiController::class, 'store']);
Route::post('/blacklist/batch', [BlacklistApiController::class, 'batchStore']);
Route::get('/blacklist/{id}', [BlacklistApiController::class, 'show']);
Route::put('/blacklist/{id}', [BlacklistApiController::class, 'update']);
Route::delete('/blacklist/{id}', [BlacklistApiController::class, 'destroy']);

// 定价规则
Route::get('/price-rules', [PriceRuleApiController::class, 'index']);
Route::post('/price-rules', [PriceRuleApiController::class, 'store']);
Route::post('/price-rules/batch', [PriceRuleApiController::class, 'batchStore']);
Route::get('/price-rules/word-library', [PriceRuleApiController::class, 'wordLibrary']);
Route::get('/price-rules/{id}', [PriceRuleApiController::class, 'show']);
Route::put('/price-rules/{id}', [PriceRuleApiController::class, 'update']);
Route::delete('/price-rules/{id}', [PriceRuleApiController::class, 'destroy']);

// 应用设置
Route::get('/settings', [SettingsApiController::class, 'index']);
Route::post('/settings', [SettingsApiController::class, 'save']);
Route::post('/settings/test-connection', [SettingsApiController::class, 'testConnection']);
Route::post('/settings/push-expire-task', [SettingsApiController::class, 'pushExpireTask']);

// 词库管理
Route::get('/word-library', [WordLibraryApiController::class, 'index']);
Route::post('/word-library', [WordLibraryApiController::class, 'store']);
Route::post('/word-library/preset', [WordLibraryApiController::class, 'preset']);
Route::get('/word-library/categories', [WordLibraryApiController::class, 'categories']);
Route::put('/word-library/{id}', [WordLibraryApiController::class, 'update']);
Route::delete('/word-library/{id}', [WordLibraryApiController::class, 'destroy']);
