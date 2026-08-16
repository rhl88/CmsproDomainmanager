<?php

namespace App\Apps\CmsproDomainmanager\Commands;

use App\Apps\CmsproDomainmanager\Services\DomainManagerService;
use App\Models\ConfigItem;
use Illuminate\Console\Command;

/**
 * 子域名到期检查定时任务
 * 每日执行：暂停到期域名 → 回收宽限期满的域名 → 记录即将到期域名
 */
class ExpireCheckCommand extends Command
{
    protected $signature = 'domainmanager:expire-check';

    protected $description = '检查子域名到期状态：暂停到期域名、回收宽限期满域名';

    private DomainManagerService $domainManager;

    public function __construct(DomainManagerService $domainManager)
    {
        parent::__construct();
        $this->domainManager = $domainManager;
    }

    public function handle(): int
    {
        $this->info('开始检查子域名到期状态...');

        // 1. 暂停到期子域名
        $suspendedCount = $this->domainManager->suspendExpiredSubdomains();
        $this->info("暂停到期子域名：{$suspendedCount} 个");

        // 2. 回收宽限期满的子域名
        $graceDays = (int) (ConfigItem::where('code', 'app_cmspro_domainmanager_expire_grace_days')->value('value') ?? 30);
        $recycledCount = $this->domainManager->recycleExpiredSubdomains($graceDays);
        $this->info("回收宽限期满子域名（宽限期 {$graceDays} 天）：{$recycledCount} 个");

        // 3. 统计即将到期的子域名（用于日志记录）
        $remindDays = (int) (ConfigItem::where('code', 'app_cmspro_domainmanager_expire_remind_days')->value('value') ?? 7);
        $expiringSubdomains = $this->domainManager->getExpiringSubdomains($remindDays);
        if ($expiringSubdomains->isNotEmpty()) {
            $this->info("即将到期（{$remindDays} 天内）的子域名：{$expiringSubdomains->count()} 个");
            foreach ($expiringSubdomains as $subdomain) {
                $this->line("  - {$subdomain->full_domain} 到期时间：{$subdomain->expired_at}");
            }
        }

        $this->info('子域名到期检查完成');
        return self::SUCCESS;
    }
}
