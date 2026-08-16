<?php

namespace App\Apps\CmsproDomainmanager\Controllers\User;

use App\Apps\CmsproDomainmanager\Models\Subdomain;
use App\Http\Controllers\Controller;

class SubdomainController extends Controller
{
    public function index()
    {
        return view('domainmanager::User.subdomain.index');
    }
}
