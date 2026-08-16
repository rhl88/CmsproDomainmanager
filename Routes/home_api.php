<?php

use App\Apps\CmsproDomainmanager\Controllers\HomeApi\QueryApiController;
use App\Apps\CmsproDomainmanager\Controllers\HomeApi\ApplyApiController;
use Illuminate\Support\Facades\Route;

Route::get('/query', [QueryApiController::class, 'query']);
Route::get('/batch-query', [QueryApiController::class, 'batchQuery']);
Route::get('/whois', [QueryApiController::class, 'whois']);
Route::get('/domains', [QueryApiController::class, 'domains']);
Route::get('/settings', [QueryApiController::class, 'settings']);
Route::get('/suggestions', [QueryApiController::class, 'suggestions']);
Route::get('/recommendations', [QueryApiController::class, 'recommendations']);

// 子域名申请（需登录）
Route::middleware(['auth:web'])->group(function () {
    Route::post('/apply', [ApplyApiController::class, 'apply']);
    Route::post('/calculate-price', [ApplyApiController::class, 'calculatePrice']);
});
