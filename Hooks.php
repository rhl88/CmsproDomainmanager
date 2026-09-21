<?php

namespace App\Apps\CmsproDomainmanager;

use App\Apps\CmsproDomainmanager\Models\Subdomain;
use App\Services\HookManager;

class Hooks
{
    public function register(HookManager $hooks): void
    {
        $hooks->registerAction('content.after_create', [$this, 'onContentCreated'], 10, 'cmspro.domainmanager');
        $hooks->registerFilter('content.list.query', [$this, 'filterContentQuery'], 10, 'cmspro.domainmanager');

        // 通知中心：子域名管理待办（申请审核）
        $hooks->registerFilter('admin.notifications.todos', function ($todos) {
            $todos[] = [
                'key'   => 'cmspro.domainmanager.subdomains.pending',
                'title' => '子域名申请待审核',
                // 0-待审核，见迁移枚举，模型无常量
                'count' => Subdomain::where('status', 0)->count(),
                'link'  => '/admin/cmspro/domainmanager/subdomains',
                'permission_code' => 'cmspro.domainmanager.subdomain.manage',
            ];
            return $todos;
        }, 10, 'cmspro.domainmanager');
    }

    public function onContentCreated($content): void
    {
    }

    public function filterContentQuery($query)
    {
        return $query;
    }
}
