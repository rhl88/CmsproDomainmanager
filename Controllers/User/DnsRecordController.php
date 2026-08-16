<?php

namespace App\Apps\CmsproDomainmanager\Controllers\User;

use App\Apps\CmsproDomainmanager\Models\Subdomain;
use App\Http\Controllers\Controller;

class DnsRecordController extends Controller
{
    public function index($id)
    {
        $subdomain = Subdomain::with('domain')->findOrFail($id);
        $currentUsername = auth('web')->user()->username ?? '';
        $isTestAccount = in_array($currentUsername, ['test', 'admin']);
        return view('domainmanager::User.subdomain.dns', compact('subdomain', 'isTestAccount'));
    }
}
