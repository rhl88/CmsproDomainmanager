<?php

use App\Apps\CmsproDomainmanager\Controllers\UserApi\SubdomainApiController;
use App\Apps\CmsproDomainmanager\Controllers\UserApi\DnsRecordApiController;
use App\Apps\CmsproDomainmanager\Controllers\UserApi\SubdomainTokenApiController;
use Illuminate\Support\Facades\Route;

// 子域名
Route::get('/subdomains', [SubdomainApiController::class, 'index']);
Route::post('/subdomains/apply', [SubdomainApiController::class, 'apply']);
Route::get('/subdomains/{id}', [SubdomainApiController::class, 'show']);
Route::post('/subdomains/{id}/renew', [SubdomainApiController::class, 'renew']);

// DNS 记录
Route::get('/subdomains/{subdomainId}/dns-records', [DnsRecordApiController::class, 'index']);
Route::post('/subdomains/{subdomainId}/dns-records', [DnsRecordApiController::class, 'store']);
Route::put('/subdomains/{subdomainId}/dns-records/{id}', [DnsRecordApiController::class, 'update']);
Route::delete('/subdomains/{subdomainId}/dns-records/{id}', [DnsRecordApiController::class, 'destroy']);
Route::put('/subdomains/{subdomainId}/sync-dns', [DnsRecordApiController::class, 'syncToProvider']);
Route::put('/subdomains/{subdomainId}/change-ns', [DnsRecordApiController::class, 'changeNameServer']);

// API Token（受限令牌，仅 deSEC）
Route::get('/subdomains/{subdomainId}/api-token', [SubdomainTokenApiController::class, 'show']);
Route::post('/subdomains/{subdomainId}/api-token', [SubdomainTokenApiController::class, 'generate']);
