<?php

use App\Apps\CmsproDomainmanager\Controllers\User\SubdomainController;
use App\Apps\CmsproDomainmanager\Controllers\User\DnsRecordController;
use Illuminate\Support\Facades\Route;

Route::get('/', [SubdomainController::class, 'index']);
Route::get('/{id}/dns', [DnsRecordController::class, 'index']);
