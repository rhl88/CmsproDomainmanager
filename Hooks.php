<?php

namespace App\Apps\CmsproDomainmanager;

use App\Services\HookManager;

class Hooks
{
    public function register(HookManager $hooks): void
    {
        $hooks->registerAction('content.after_create', [$this, 'onContentCreated'], 10, 'cmspro.domainmanager');
        $hooks->registerFilter('content.list.query', [$this, 'filterContentQuery'], 10, 'cmspro.domainmanager');
    }

    public function onContentCreated($content): void
    {
    }

    public function filterContentQuery($query)
    {
        return $query;
    }
}
