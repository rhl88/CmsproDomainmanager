<?php

namespace App\Apps\CmsproDomainmanager\Controllers\Admin;

use App\Http\Controllers\Controller;

class WordLibraryController extends Controller
{
    public function index()
    {
        return view('CmsproDomainmanager::Admin.word_library.index');
    }
}
