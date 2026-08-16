<?php

namespace App\Apps\CmsproDomainmanager\Controllers\Admin;

use App\Apps\CmsproDomainmanager\Models\PriceRule;
use App\Http\Controllers\Controller;

class PriceRuleController extends Controller
{
    public function index()
    {
        return view('domainmanager::Admin.price_rule.index');
    }

    public function create()
    {
        return view('domainmanager::Admin.price_rule.form');
    }

    public function edit($id)
    {
        $priceRule = PriceRule::findOrFail($id);
        return view('domainmanager::Admin.price_rule.form', compact('priceRule'));
    }
}
