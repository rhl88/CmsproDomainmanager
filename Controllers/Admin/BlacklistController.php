<?php

namespace App\Apps\CmsproDomainmanager\Controllers\Admin;

use App\Apps\CmsproDomainmanager\Models\Blacklist;
use App\Http\Controllers\Controller;

class BlacklistController extends Controller
{
    public function index()
    {
        return view('domainmanager::Admin.blacklist.index');
    }

    public function create()
    {
        return view('domainmanager::Admin.blacklist.form');
    }

    public function edit($id)
    {
        $item = Blacklist::findOrFail($id);
        return view('domainmanager::Admin.blacklist.form', compact('item'));
    }
}
