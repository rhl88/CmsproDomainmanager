<?php

use App\Apps\CmsproDomainmanager\Controllers\Home\DomainController;
use Illuminate\Support\Facades\Route;

// 路由由 ServiceProvider 通过 Route::prefix() 或 Route::domain() 包裹注册
// 路径前缀模式：访问 /domain/（prefix=domain + /）
// 子域名模式：访问 /（domain 绑定 + /）
Route::get('/', [DomainController::class, 'index']);
