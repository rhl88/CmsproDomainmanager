<?php

namespace App\Apps\CmsproDomainmanager\Controllers\Admin;

use App\Apps\CmsproDomainmanager\Models\Subdomain;
use App\Http\Controllers\Controller;

class SubdomainController extends Controller
{
    public function index()
    {
        return view('domainmanager::Admin.subdomain.index');
    }

    /**
     * 子域名详情页
     */
    public function show(int $id)
    {
        $subdomain = Subdomain::with(['domain', 'user', 'dnsRecords'])->findOrFail($id);

        return view('domainmanager::Admin.subdomain.detail', compact('subdomain'));
    }
}
