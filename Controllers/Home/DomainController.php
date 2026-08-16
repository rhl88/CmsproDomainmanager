<?php

namespace App\Apps\CmsproDomainmanager\Controllers\Home;

use App\Http\Controllers\Controller;

class DomainController extends Controller
{
    public function index()
    {
        return view('domainmanager::Home.domain.index');
    }
}
