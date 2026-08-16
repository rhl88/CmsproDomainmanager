<?php

namespace App\Apps\CmsproDomainmanager\Controllers\Admin;

use App\Apps\CmsproDomainmanager\Models\Domain;
use App\Apps\CmsproDomainmanager\Models\Subdomain;
use App\Http\Controllers\Controller;

class DomainController extends Controller
{
    public function index()
    {
        return view('domainmanager::Admin.domain.index');
    }

    public function create()
    {
        return view('domainmanager::Admin.domain.form');
    }

    public function edit($id)
    {
        $domain = Domain::findOrFail($id);
        return view('domainmanager::Admin.domain.form', compact('domain'));
    }
}
