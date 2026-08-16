<?php

namespace App\Apps\CmsproDomainmanager\Controllers\Admin;

use App\Http\Controllers\Controller;

class SettingsController extends Controller
{
    public function index()
    {
        return view('domainmanager::Admin.settings.index');
    }
}
