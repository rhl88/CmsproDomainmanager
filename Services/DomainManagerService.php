<?php

namespace App\Apps\CmsproDomainmanager\Services;

use App\Apps\CmsproDomainmanager\Models\Blacklist;
use App\Apps\CmsproDomainmanager\Models\Domain;
use App\Apps\CmsproDomainmanager\Models\PriceRule;
use App\Apps\CmsproDomainmanager\Models\Subdomain;
use App\Apps\CmsproDomainmanager\Models\DnsRecord;
use App\Apps\Finance\Services\AccountService as FinanceAccountService;
use App\Models\ConfigItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 子域名管理核心业务服务
 */
class DomainManagerService
{
    private ?FinanceAccountService $financeService;

    public function __construct()
    {
        // 延迟加载 Finance 服务（如果应用已安装）
        try {
            if (class_exists(FinanceAccountService::class)) {
                $this->financeService = app(FinanceAccountService::class);
            }
        } catch (\Throwable) {
            $this->financeService = null;
        }
    }
    /**
     * 查询子域名是否可申请
     */
    public function checkSubdomainAvailability(string $fullSubdomain): array
    {
        // 解析域名
        $parts = explode('.', $fullSubdomain);
        if (count($parts) < 3) {
            return ['available' => false, 'reason' => '域名格式不正确'];
        }

        $prefix = $parts[0];
        $mainDomain = implode('.', array_slice($parts, 1));

        // 查找主域名
        $domain = Domain::where('domain', $mainDomain)->where('status', 1)->first();
        if (!$domain) {
            return ['available' => false, 'reason' => '主域名不存在或未启用'];
        }

        // 检查是否已存在
        $existing = Subdomain::where('full_domain', $fullSubdomain)->first();
        if ($existing) {
            if (in_array($existing->status, [0, 1])) {
                return ['available' => false, 'reason' => '该子域名已被申请'];
            }
            // 已回收的可以重新申请
        }

        // 检查黑名单
        $blacklisted = Blacklist::where('domain_id', $domain->id)
            ->where('prefix', $prefix)
            ->where('status', 1)
            ->exists();

        if ($blacklisted) {
            return ['available' => false, 'reason' => '该子域名已被系统保留，不可申请'];
        }

        // 检查通配黑名单
        $wildcardBlacklisted = Blacklist::where('domain_id', $domain->id)
            ->where('prefix', '*')
            ->where('status', 1)
            ->exists();

        if ($wildcardBlacklisted) {
            return ['available' => false, 'reason' => '该主域名下暂时暂停对外申请'];
        }

        // 检查最大数量限制
        if ($domain->max_subdomains > 0 && $domain->apply_count >= $domain->max_subdomains) {
            return ['available' => false, 'reason' => '该主域名下子域名数量已达上限'];
        }

        // 计算价格
        $price = $this->calculatePrice($domain->id, $prefix);

        return [
            'available' => true,
            'price' => $price['price'],
            'is_premium' => $price['is_premium'],
            'domain_id' => $domain->id,
            'domain' => $domain->domain,
        ];
    }

    /**
     * 计算子域名价格
     */
    public function calculatePrice(int $domainId, string $prefix): array
    {
        // 查找匹配的定价规则
        $rules = PriceRule::where('domain_id', $domainId)
            ->where('status', 1)
            ->orderByRaw("FIELD(price_type, 'reserved', 'premium')")
            ->get();

        foreach ($rules as $rule) {
            if ($this->matchPattern($rule->prefix_pattern, $prefix)) {
                return [
                    'price' => (float) $rule->price,
                    'is_premium' => $rule->price_type === 'premium' ? 1 : 0,
                    'rule_name' => $rule->name,
                ];
            }
        }

        // 默认价格（从独立配置项读取，与 SettingsApiController 存储方式一致）
        $price = ConfigItem::where('code', 'app_cmspro_domainmanager_default_price')->value('value') ?? 0;

        return [
            'price' => (float) $price,
            'is_premium' => 0,
            'rule_name' => '默认价格',
        ];
    }

    /**
     * 匹配前缀模式
     */
    private function matchPattern(string $pattern, string $prefix): bool
    {
        // 完全匹配
        if ($pattern === $prefix) {
            return true;
        }

        // 通配符匹配：vip-* 匹配 vip-abc
        if (str_contains($pattern, '*')) {
            $regex = '/^' . str_replace('\*', '.+', preg_quote($pattern, '/')) . '$/';
            return (bool) preg_match($regex, $prefix);
        }

        return false;
    }

    /**
     * 申请子域名
     */
    public function applySubdomain(array $data): Subdomain
    {
        $domain = Domain::findOrFail($data['domain_id']);

        $fullDomain = $data['prefix'] . '.' . $domain->domain;

        // 检查是否可申请
        $check = $this->checkSubdomainAvailability($fullDomain);
        if (!$check['available']) {
            throw new \RuntimeException($check['reason']);
        }

        // 检查是否需审核
        $needReview = ConfigItem::where('code', 'app_cmspro_domainmanager_apply_need_review')->value('value') ?? '0';
        $status = $needReview === '1' ? 0 : 1;

        $subdomain = Subdomain::create([
            'domain_id' => $domain->id,
            'prefix' => $data['prefix'],
            'full_domain' => $fullDomain,
            'user_id' => $data['user_id'] ?? null,
            'price' => $check['price'],
            'status' => $status,
            'is_premium' => $check['is_premium'],
        ]);

        // 更新主域名申请计数
        $domain->increment('apply_count');

        // 自动开通的逻辑：同步到 DNS 服务商（NS记录 + 子域名作为独立域名添加）
        if ($status === 1) {
            try {
                $this->syncSubdomainToProviderWithNs($subdomain);
            } catch (\Throwable $e) {
                Log::error('同步子域名到DNS服务商失败', [
                    'subdomain_id' => $subdomain->id,
                    'error' => $e->getMessage(),
                ]);
            }

            // 开通后自动签发受限 API 令牌（仅 deSEC，内部容错不影响主流程）
            $this->issueSubdomainToken($subdomain);
        }

        return $subdomain;
    }

    /**
     * 审核通过子域名
     */
    public function approveSubdomain(int $subdomainId): Subdomain
    {
        $subdomain = Subdomain::findOrFail($subdomainId);
        $subdomain->update(['status' => 1]);

        try {
            $this->syncSubdomainToProviderWithNs($subdomain);
        } catch (\Throwable $e) {
            Log::error('同步子域名到DNS服务商失败', [
                'subdomain_id' => $subdomain->id,
                'error' => $e->getMessage(),
            ]);
        }

        // 审核通过后自动签发受限 API 令牌（仅 deSEC，内部容错不影响主流程）
        $this->issueSubdomainToken($subdomain->fresh());

        return $subdomain;
    }

    /**
     * 回收子域名
     */
    public function recycleSubdomain(int $subdomainId): bool
    {
        $subdomain = Subdomain::findOrFail($subdomainId);

        // 清空 DNS 记录
        $dnsRecords = DnsRecord::where('subdomain_id', $subdomainId)->get();
        foreach ($dnsRecords as $record) {
            $record->delete();
        }

        // 更新状态为已回收
        $subdomain->update([
            'status' => 3,
            'user_id' => null,
        ]);

        // 更新主域名计数
        Domain::where('id', $subdomain->domain_id)->decrement('apply_count');

        // 非开通状态：吊销子域名令牌（内部容错不影响主流程）
        $this->revokeSubdomainToken($subdomain);

        return true;
    }

    /**
     * 同步子域名到 DNS 服务商
     */
    public function syncSubdomainToProvider(Subdomain $subdomain): void
    {
        $domain = $subdomain->domain;

        // 如果主域名尚未同步到 DNSPod，先同步主域名
        if (!$domain->dns_provider_domain_id) {
            try {
                $provider = DnsProviderFactory::createByName($domain->dns_provider);
                $domainInfo = $provider->getDomainInfo($domain->domain);
                if ($domainInfo) {
                    $domain->update([
                        'dns_provider_domain_id' => $domainInfo['domain_id'],
                        'ns_servers' => !empty($domainInfo['ns_servers']) ? implode(',', $domainInfo['ns_servers']) : null,
                    ]);
                } else {
                    $result = $provider->addDomain($domain->domain);
                    $domain->update([
                        'dns_provider_domain_id' => $result['domain_id'],
                        'ns_servers' => !empty($result['ns_servers']) ? implode(',', $result['ns_servers']) : null,
                    ]);
                }
                $domain = $domain->fresh();
            } catch (\Throwable $e) {
                Log::error('同步主域名到DNSPod失败', [
                    'domain' => $domain->domain,
                    'error' => $e->getMessage(),
                ]);
                return;
            }
        }

        $provider = DnsProviderFactory::createByName($domain->dns_provider);

        // 添加默认 A 记录（在主域名下操作，传递主域名）
        $result = $provider->addRecord(
            $domain->domain,
            $subdomain->prefix,
            'A',
            '127.0.0.1',
            600
        );

        if (!empty($result['record_id'])) {
            $subdomain->update(['dns_provider_subdomain_id' => $result['record_id']]);
        }
    }

    /**
     * 判断子域名是否使用 deSEC 服务商
     */
    public function isDesec(Subdomain $subdomain): bool
    {
        return $subdomain->domain !== null && $subdomain->domain->dns_provider === 'desec';
    }

    /**
     * 解析 DNS 记录所属的 zone 名称
     * deSEC 为单 zone 模型（主域名），其余服务商为子域名独立域名或主域名
     */
    public function resolveRecordZoneName(Subdomain $subdomain): string
    {
        if ($this->isDesec($subdomain)) {
            return $subdomain->domain->domain;
        }

        return $subdomain->dns_provider_domain_id ? $subdomain->full_domain : $subdomain->domain->domain;
    }

    /**
     * 将用户输入的记录名换算为服务商侧记录名
     * deSEC 单 zone 模型下，子域名记录需带前缀（如用户输入 www → www.blog；@ 或空 → blog）
     */
    public function resolveRecordName(Subdomain $subdomain, string $name): string
    {
        if (! $this->isDesec($subdomain)) {
            return $name;
        }

        $prefix = $subdomain->prefix;
        if ($name === '' || $name === '@') {
            return $prefix;
        }

        return $name . '.' . $prefix;
    }

    /**
     * 确保子域名已在 DNS 服务商侧就绪，返回刷新后的实例
     */
    public function ensureSubdomainSynced(Subdomain $subdomain): Subdomain
    {
        if ($this->isDesec($subdomain)) {
            $this->syncSubdomainToProvider($subdomain);

            return $subdomain->fresh();
        }

        if (! $subdomain->dns_provider_domain_id) {
            $this->syncSubdomainToProviderWithNs($subdomain);

            return $subdomain->fresh();
        }

        return $subdomain;
    }

    /**
     * deSEC 单 zone 模型下，清除子域名在主 zone 内的全部记录
     */
    private function purgeSubdomainRecordsInMainZone(Subdomain $subdomain): void
    {
        $domain = $subdomain->domain;
        if (! $domain) {
            return;
        }

        $provider = DnsProviderFactory::createByName($domain->dns_provider);
        $rrsets = $provider->getRecords($domain->domain);
        $prefix = $subdomain->prefix;

        foreach ($rrsets['records'] ?? [] as $record) {
            if (! $this->belongsToSubdomain($record['name'] ?? '', $prefix)) {
                continue;
            }

            try {
                $provider->deleteRecord(
                    $domain->domain,
                    $record['record_id'],
                    $record['value'] ?? null,
                    $record['priority'] ?? null
                );
            } catch (\Throwable $e) {
                Log::warning('deSEC 清除子域名记录失败', [
                    'subdomain_id' => $subdomain->id,
                    'record_id' => $record['record_id'],
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * 判断 deSEC 记录名是否属于指定子域名前缀（含默认记录与前缀下的子记录）
     */
    private function belongsToSubdomain(string $recordName, string $prefix): bool
    {
        if ($recordName === '' || $recordName === '@') {
            return false;
        }

        return $recordName === $prefix || str_ends_with($recordName, '.' . $prefix);
    }

    /**
     * 签发子域名受限令牌（失败仅记日志，不影响主流程）
     */
    public function issueSubdomainToken(Subdomain $subdomain): void
    {
        if (! $this->isDesec($subdomain)) {
            return;
        }

        try {
            app(SubdomainTokenService::class)->issue($subdomain);
        } catch (\Throwable $e) {
            Log::error('签发子域名 API 令牌失败', [
                'subdomain_id' => $subdomain->id,
                'full_domain' => $subdomain->full_domain,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 吊销子域名受限令牌（失败仅记日志，不影响主流程）
     */
    public function revokeSubdomainToken(Subdomain $subdomain): void
    {
        try {
            app(SubdomainTokenService::class)->revoke($subdomain);
        } catch (\Throwable $e) {
            Log::error('吊销子域名 API 令牌失败', [
                'subdomain_id' => $subdomain->id,
                'full_domain' => $subdomain->full_domain,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 同步 DNS 记录到服务商
     * 优先使用子域名自己的 dns_provider_domain_id（即 DNSPod 中子域名作为独立域名添加后的 ID）
     */
    public function syncDnsRecordsToProvider(Subdomain $subdomain): bool
    {
        $domain = $subdomain->domain;

        $isDesec = $this->isDesec($subdomain);

        // 非 deSEC：子域名尚未作为独立域名添加时先同步（deSEC 走单 zone 模型，无需独立域名）
        if (! $isDesec && ! $subdomain->dns_provider_domain_id) {
            $this->syncSubdomainToProviderWithNs($subdomain);
            $subdomain = $subdomain->fresh();
            $domain = $subdomain->domain;
        }

        // 确定 zone：deSEC 为主域名，其余服务商在子域名独立域名添加后用 full_domain
        $domainName = $this->resolveRecordZoneName($subdomain);

        if (!$domainName) {
            throw new \RuntimeException('DNS服务商域名未配置');
        }

        $provider = DnsProviderFactory::createByName($domain->dns_provider);
        $records = DnsRecord::where('subdomain_id', $subdomain->id)->where('status', 1)->get();

        // deSEC 为 RRset 聚合模型，更新需按「服务商侧现有值」做值级替换；
        // 若以本地目标值充当原值，本地值变更后服务商侧旧值会残留在 RRset 中
        $providerValues = $isDesec ? $this->fetchProviderRecordValueMap($provider, $domainName) : [];

        foreach ($records as $record) {
            $recordName = $this->resolveRecordName($subdomain, $record->name);

            try {
                if ($record->dns_provider_record_id) {
                    [$currentValue, $currentPriority] = $this->shiftProviderRecordValue(
                        $providerValues,
                        $record->dns_provider_record_id
                    );

                    $provider->updateRecord(
                        $domainName,
                        $record->dns_provider_record_id,
                        $recordName,
                        $record->record_type,
                        $record->value,
                        $record->ttl,
                        $record->priority,
                        $currentValue,
                        $currentPriority
                    );
                } else {
                    $result = $provider->addRecord(
                        $domainName,
                        $recordName,
                        $record->record_type,
                        $record->value,
                        $record->ttl,
                        $record->priority
                    );
                    if (!empty($result['record_id'])) {
                        $record->update(['dns_provider_record_id' => $result['record_id']]);
                    }
                }
            } catch (\Throwable $e) {
                Log::error('同步DNS记录失败', [
                    'record_id' => $record->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return true;
    }

    /**
     * 查询服务商侧记录并构建 record_id → 现有值队列 映射
     * 同一 record_id（RRset 的 subname/type）可含多个值，按顺序排队供逐条消费
     *
     * @return array<string, array<int, array{value: string|null, priority: int|null}>>
     */
    private function fetchProviderRecordValueMap(DnsProviderInterface $provider, string $domainName): array
    {
        $map = [];

        try {
            foreach ($provider->getRecords($domainName)['records'] ?? [] as $item) {
                $recordId = $item['record_id'] ?? '';
                if ($recordId === '') {
                    continue;
                }

                $map[$recordId][] = [
                    'value' => $item['value'] ?? null,
                    'priority' => $item['priority'] ?? null,
                ];
            }
        } catch (\Throwable $e) {
            // 查询失败时退化为「新增」语义，避免阻断同步
            Log::warning('查询服务商侧 DNS 记录失败，同步将按新增处理', [
                'domain' => $domainName,
                'error' => $e->getMessage(),
            ]);
        }

        return $map;
    }

    /**
     * 从映射中出队一条服务商侧现有值，供 updateRecord 做值级替换
     *
     * @param array<string, array<int, array{value: string|null, priority: int|null}>> $map
     * @return array{0: string|null, 1: int|null} [原值, 原优先级]
     */
    private function shiftProviderRecordValue(array &$map, string $recordId): array
    {
        if (empty($map[$recordId])) {
            return [null, null];
        }

        $item = array_shift($map[$recordId]);

        return [$item['value'], $item['priority']];
    }

    /**
     * 获取子域名完整信息（含 Whois 数据）
     */
    public function getSubdomainWhois(string $fullDomain, ?int $currentUserId = null): array
    {
        // 先检查是否在黑名单中
        $parts = explode('.', $fullDomain);
        if (count($parts) >= 3) {
            $prefix = $parts[0];
            $mainDomain = implode('.', array_slice($parts, 1));

            $domain = Domain::where('domain', $mainDomain)->where('status', 1)->first();
            if ($domain) {
                $blacklisted = Blacklist::where('domain_id', $domain->id)
                    ->where(function ($q) use ($prefix) {
                        $q->where('prefix', $prefix)->orWhere('prefix', '*');
                    })
                    ->where('status', 1)
                    ->exists();

                if ($blacklisted) {
                    return [
                        'domain' => $fullDomain,
                        'registered' => false,
                        'message' => '该域名已被系统保留，不可申请',
                        'reason' => 'blacklisted',
                    ];
                }
            }
        }

        $subdomain = Subdomain::with('domain')
            ->where('full_domain', $fullDomain)
            ->first();

        if (!$subdomain) {
            return [
                'domain' => $fullDomain,
                'registered' => false,
                'message' => '该域名未注册',
            ];
        }

        $isOwner = $currentUserId && $subdomain->user_id === $currentUserId;

        $info = [
            'domain' => $subdomain->full_domain,
            'registered' => true,
            'status' => $subdomain->status,
            'status_text' => match ($subdomain->status) {
                0 => '待审核',
                1 => '已开通',
                2 => '已禁用',
                3 => '已回收',
                default => '未知',
            },
            'create_time' => $subdomain->create_time?->format('Y-m-d H:i:s'),
            'expired_at' => $subdomain->expired_at?->format('Y-m-d H:i:s'),
        ];

        // 注册者信息（类似正规 whois 查询，脱敏展示）
        $owner = \App\Models\User::find($subdomain->user_id);
        if ($owner) {
            $info['registrant'] = [
                'username' => $owner->username ?? '-',
                'nickname' => $owner->nickname ?? '-',
                'email' => $owner->email ? $this->maskEmail($owner->email) : '-',
                'phone' => $owner->phone ? $this->maskPhone($owner->phone) : '-',
            ];
        }

        // DNS 记录仅域名主人可见
        if ($isOwner) {
            $info['dns_records'] = $subdomain->dnsRecords()
                ->where('status', 1)
                ->get(['record_type', 'name', 'value', 'ttl', 'priority'])
                ->toArray();
            $info['is_owner'] = true;
        }

        return $info;
    }

    /**
     * 脱敏邮箱
     */
    private function maskEmail(string $email): string
    {
        $parts = explode('@', $email);
        if (count($parts) !== 2) return '***';
        $name = $parts[0];
        $domain = $parts[1];
        if (strlen($name) <= 2) {
            return $name[0] . '***@' . $domain;
        }
        return substr($name, 0, 2) . '***@' . $domain;
    }

    /**
     * 脱敏手机号
     */
    private function maskPhone(string $phone): string
    {
        if (strlen($phone) >= 7) {
            return substr($phone, 0, 3) . '****' . substr($phone, -4);
        }
        return '***';
    }

    /**
     * 暂停到期子域名
     * 将已过期的已开通子域名状态改为已禁用，并在DNS服务商侧暂停解析
     * @return int 暂停的子域名数量
     */
    public function suspendExpiredSubdomains(): int
    {
        $expiredSubdomains = Subdomain::where('status', 1)
            ->whereNotNull('expired_at')
            ->where('expired_at', '<', now())
            ->get();

        $count = 0;
        foreach ($expiredSubdomains as $subdomain) {
            try {
                DB::transaction(function () use ($subdomain) {
                    $subdomain->update(['status' => 2]);
                });

                // 在DNS服务商侧暂停解析并吊销令牌（涉及外部 HTTP 调用，放在事务外避免长事务）
                $this->suspendDnsProviderDomain($subdomain);

                $count++;
                Log::info('子域名已到期暂停', [
                    'subdomain_id' => $subdomain->id,
                    'full_domain' => $subdomain->full_domain,
                    'expired_at' => $subdomain->expired_at,
                ]);
            } catch (\Throwable $e) {
                Log::error('暂停到期子域名失败', [
                    'subdomain_id' => $subdomain->id,
                    'full_domain' => $subdomain->full_domain,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $count;
    }

    /**
     * 回收超期子域名
     * 已禁用状态超过宽限期的子域名将被回收，清除DNS记录并释放域名
     * @param int $graceDays 宽限期天数，禁用超过此天数后回收
     * @return int 回收的子域名数量
     */
    public function recycleExpiredSubdomains(int $graceDays): int
    {
        $cutoffDate = now()->subDays($graceDays);

        // 查找已禁用且过期时间超过宽限期的子域名
        $recyclableSubdomains = Subdomain::where('status', 2)
            ->whereNotNull('expired_at')
            ->where('expired_at', '<', $cutoffDate)
            ->get();

        $count = 0;
        foreach ($recyclableSubdomains as $subdomain) {
            try {
                $this->recycleSubdomainWithDns($subdomain);
                $count++;
                Log::info('子域名已到期回收', [
                    'subdomain_id' => $subdomain->id,
                    'full_domain' => $subdomain->full_domain,
                    'expired_at' => $subdomain->expired_at,
                ]);
            } catch (\Throwable $e) {
                Log::error('回收到期子域名失败', [
                    'subdomain_id' => $subdomain->id,
                    'full_domain' => $subdomain->full_domain,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $count;
    }

    /**
     * 获取即将到期的子域名列表（用于到期提醒）
     * @param int $remindDays 提前几天提醒
     * @return \Illuminate\Support\Collection
     */
    public function getExpiringSubdomains(int $remindDays): \Illuminate\Support\Collection
    {
        $startDate = now();
        $endDate = now()->addDays($remindDays);

        return Subdomain::with('domain')
            ->where('status', 1)
            ->whereNotNull('expired_at')
            ->whereBetween('expired_at', [$startDate, $endDate])
            ->get();
    }

    /**
     * 在DNS服务商侧暂停子域名解析
     */
    private function suspendDnsProviderDomain(Subdomain $subdomain): void
    {
        $domain = $subdomain->domain;
        if (!$domain || !$domain->dns_provider) {
            return;
        }

        try {
            $provider = DnsProviderFactory::createByName($domain->dns_provider);

            if ($this->isDesec($subdomain)) {
                // deSEC 单 zone 模型：仅清除本子域名记录，避免 setDomainStatus 清空整个主 zone
                $this->purgeSubdomainRecordsInMainZone($subdomain);
            } elseif ($subdomain->dns_provider_domain_id) {
                // 如果子域名在DNS服务商侧作为独立域名存在，暂停该域名
                $provider->setDomainStatus($subdomain->full_domain, 'DISABLE');
            }

            $subdomain->update(['dns_provider_status' => 'DISABLE']);

            // 非开通状态：吊销子域名令牌
            $this->revokeSubdomainToken($subdomain);
        } catch (\Throwable $e) {
            Log::warning('DNS服务商暂停子域名失败', [
                'subdomain_id' => $subdomain->id,
                'full_domain' => $subdomain->full_domain,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 在DNS服务商侧恢复子域名解析
     */
    private function resumeDnsProviderDomain(Subdomain $subdomain): void
    {
        $domain = $subdomain->domain;
        if (!$domain || !$domain->dns_provider) {
            return;
        }

        try {
            $provider = DnsProviderFactory::createByName($domain->dns_provider);

            if ($this->isDesec($subdomain)) {
                // deSEC：重写子域名默认记录（解析记录在下方统一同步）
                $this->syncSubdomainToProvider($subdomain);
            } elseif ($subdomain->dns_provider_domain_id) {
                // 如果子域名在DNS服务商侧作为独立域名存在，恢复该域名
                $provider->setDomainStatus($subdomain->full_domain, 'ENABLE');
            }

            $subdomain->update(['dns_provider_status' => 'ENABLE']);

            // deSEC 等不支持域名状态 API 的服务商在暂停时会清空记录，启用后需重新同步记录恢复解析
            // 对 DNSPod 等支持状态 API 的服务商为幂等操作，无副作用
            $this->syncDnsRecordsToProvider($subdomain->fresh());

            // 受限令牌的重新签发由调用方负责：renewSubdomain() 在恢复流程末尾调用 issueSubdomainToken()，此处不重复签发
        } catch (\Throwable $e) {
            Log::warning('DNS服务商恢复子域名失败', [
                'subdomain_id' => $subdomain->id,
                'full_domain' => $subdomain->full_domain,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 回收子域名（含DNS清理）
     * 相比 recycleSubdomain 增加了DNS服务商侧的域名删除
     */
    private function recycleSubdomainWithDns(Subdomain $subdomain): void
    {
        DB::transaction(function () use ($subdomain) {
            // 清空本地 DNS 记录
            DnsRecord::where('subdomain_id', $subdomain->id)->delete();

            // 在DNS服务商侧删除子域名（作为独立域名）
            $this->deleteDnsProviderDomain($subdomain);

            // 更新状态为已回收
            $subdomain->update([
                'status' => 3,
                'user_id' => null,
                'dns_provider_subdomain_id' => null,
                'dns_provider_domain_id' => null,
                'dns_provider_status' => null,
            ]);

            // 更新主域名计数
            Domain::where('id', $subdomain->domain_id)->decrement('apply_count');
        });

        // 事务提交后吊销令牌（涉及外部 HTTP 调用，避免长事务）
        $this->revokeSubdomainToken($subdomain);
    }

    /**
     * 在DNS服务商侧删除子域名
     * - deSEC 单 zone 模型：清除主 zone 内该子域名前缀及其下级的全部记录
     * - DNSPod：删除子域名独立域名，或主域名下对应的委派记录
     * 注意：受限令牌的吊销由调用方在事务外统一执行（recycleSubdomainWithDns / 后台删除接口），此处不重复吊销
     */
    public function deleteDnsProviderDomain(Subdomain $subdomain): void
    {
        $domain = $subdomain->domain;
        if (!$domain || !$domain->dns_provider) {
            return;
        }

        try {
            $provider = DnsProviderFactory::createByName($domain->dns_provider);

            if ($this->isDesec($subdomain)) {
                // deSEC 单 zone 模型：清除本子域名在主 zone 内的全部记录
                $this->purgeSubdomainRecordsInMainZone($subdomain);
            } elseif ($subdomain->dns_provider_domain_id) {
                // 如果子域名在DNS服务商侧作为独立域名存在，删除它
                $provider->deleteDomain($subdomain->full_domain);
            } elseif ($subdomain->dns_provider_subdomain_id) {
                // 如果子域名只是主域名下的一条记录，删除该记录
                $provider->deleteRecord($domain->domain, $subdomain->dns_provider_subdomain_id);
            }
        } catch (\Throwable $e) {
            Log::warning('DNS服务商删除子域名失败', [
                'subdomain_id' => $subdomain->id,
                'full_domain' => $subdomain->full_domain,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 修改子域名 DNS 服务器
     */
    public function changeNameServer(Subdomain $subdomain, array $nameServers): bool
    {
        $domain = $subdomain->domain;
        if ($domain->dns_provider_domain_id) {
            $provider = DnsProviderFactory::createByName($domain->dns_provider);
            return $provider->changeNameServers($domain->dns_provider_domain_id, $nameServers);
        }

        return false;
    }

    /**
     * 根据主域名计算价格（供前端调用）
     */
    public function calculatePriceByDomain(string $mainDomain, string $prefix): array
    {
        $domain = Domain::where('domain', $mainDomain)->where('status', 1)->first();
        if (!$domain) {
            return ['price' => 0, 'is_premium' => 0];
        }

        return $this->calculatePrice($domain->id, $prefix);
    }

    /**
     * 申请子域名（含支付）
     * @param string $fullDomain 完整子域名
     * @param int $userId 用户ID
     * @param int $years 注册年限
     * @return array ['subdomain' => Subdomain, 'message' => string]
     * @throws \RuntimeException
     */
    public function applySubdomainWithPayment(string $fullDomain, int $userId, int $years): array
    {
        // 解析域名
        $parts = explode('.', $fullDomain);
        if (count($parts) < 3) {
            throw new \RuntimeException('域名格式不正确');
        }

        $prefix = $parts[0];
        $mainDomain = implode('.', array_slice($parts, 1));

        // 查找主域名
        $domain = Domain::where('domain', $mainDomain)->where('status', 1)->first();
        if (!$domain) {
            throw new \RuntimeException('主域名不存在或未启用');
        }

        // 检查是否可申请
        $check = $this->checkSubdomainAvailability($fullDomain);
        if (!$check['available']) {
            throw new \RuntimeException($check['reason']);
        }

        $pricePerYear = $check['price'];

        // 免费域名注册年限校验（受后台设置控制）
        if ($pricePerYear <= 0) {
            $maxYears = (int) (ConfigItem::where('code', 'app_cmspro_domainmanager_free_max_years')->value('value') ?? 10);
            if ($years > $maxYears) {
                throw new \RuntimeException("免费域名最多可注册 {$maxYears} 年");
            }
        }

        $totalPrice = $pricePerYear * $years;

        // 付费域名：扣费
        if ($totalPrice > 0) {
            if (!$this->financeService) {
                throw new \RuntimeException('财务应用未安装，无法完成支付');
            }

            // 获取默认资金类型
            $currencyType = \App\Apps\Finance\Models\CurrencyType::where('status', 1)->orderBy('sort')->first();
            if (!$currencyType) {
                throw new \RuntimeException('未找到可用的资金类型');
            }

            // 检查余额
            $balance = $this->financeService->getBalance($userId, $currencyType->id);
            if ($balance < $totalPrice) {
                throw new \RuntimeException("余额不足，需要 ¥{$totalPrice}，当前余额 ¥{$balance}");
            }

            // 扣费
            $this->financeService->deduct(
                $userId,
                $currencyType->id,
                $totalPrice,
                'cmspro.domainmanager.apply',
                $fullDomain,
                "申请子域名 {$fullDomain}，{$years} 年，费用 ¥{$totalPrice}"
            );
        }

        // 检查是否需审核
        $needReview = ConfigItem::where('code', 'app_cmspro_domainmanager_apply_need_review')->value('value') ?? '0';
        $status = $needReview === '1' ? 0 : 1;

        // 计算过期时间
        $expiredAt = now()->addYears($years);

        // 创建子域名记录
        $subdomain = Subdomain::create([
            'domain_id' => $domain->id,
            'prefix' => $prefix,
            'full_domain' => $fullDomain,
            'user_id' => $userId,
            'price' => $pricePerYear,
            'status' => $status,
            'is_premium' => $check['is_premium'],
            'expired_at' => $expiredAt,
        ]);

        // 更新主域名申请计数
        $domain->increment('apply_count');

        // 自动开通：同步到 DNS 服务商
        if ($status === 1) {
            try {
                $this->syncSubdomainToProviderWithNs($subdomain);
            } catch (\Throwable $e) {
                Log::error('同步子域名到DNS服务商失败', [
                    'subdomain_id' => $subdomain->id,
                    'error' => $e->getMessage(),
                ]);
            }

            // 开通后自动签发受限 API 令牌（仅 deSEC，内部容错不影响主流程）
            $this->issueSubdomainToken($subdomain);
        }

        $message = $totalPrice > 0
            ? "申请成功，已扣除 ¥{$totalPrice}（{$years} 年）"
            : "申请成功（{$years} 年）";

        return [
            'subdomain' => $subdomain,
            'message' => $message,
        ];
    }

    /**
     * 续期子域名
     * 支持已开通和已禁用（到期暂停）状态的续期，续期后自动恢复DNS解析
     */
    public function renewSubdomain(int $subdomainId, int $userId, int $years = 1): array
    {
        $subdomain = Subdomain::where('id', $subdomainId)
            ->where('user_id', $userId)
            ->first();

        if (!$subdomain) {
            throw new \RuntimeException('子域名不存在');
        }

        if (!in_array($subdomain->status, [1, 2])) {
            throw new \RuntimeException('当前状态不允许续期');
        }

        $pricePerYear = (float) $subdomain->price;

        // 免费域名续期年限校验（受后台设置控制）
        if ($pricePerYear <= 0) {
            $maxYears = (int) (ConfigItem::where('code', 'app_cmspro_domainmanager_free_renew_max_years')->value('value') ?? 10);
            if ($years > $maxYears) {
                throw new \RuntimeException("免费域名最多可续期 {$maxYears} 年");
            }
        }

        $totalPrice = $pricePerYear * $years;

        // 付费域名：扣费
        if ($totalPrice > 0) {
            if (!$this->financeService) {
                throw new \RuntimeException('财务应用未安装，无法完成支付');
            }

            $currencyType = \App\Apps\Finance\Models\CurrencyType::where('status', 1)->orderBy('sort')->first();
            if (!$currencyType) {
                throw new \RuntimeException('未找到可用的资金类型');
            }

            $balance = $this->financeService->getBalance($userId, $currencyType->id);
            if ($balance < $totalPrice) {
                throw new \RuntimeException("余额不足，需要 ¥{$totalPrice}，当前余额 ¥{$balance}");
            }

            $this->financeService->deduct(
                $userId,
                $currencyType->id,
                $totalPrice,
                'cmspro.domainmanager.renew',
                $subdomain->full_domain,
                "续期子域名 {$subdomain->full_domain}，{$years} 年，费用 ¥{$totalPrice}"
            );
        }

        // 延长过期时间
        $currentExpired = $subdomain->expired_at ? \Carbon\Carbon::parse($subdomain->expired_at) : now();
        $newExpired = $currentExpired->addYears($years);

        $updateData = ['expired_at' => $newExpired];

        // 如果是已禁用（到期暂停）状态，续期后恢复为已开通
        $wasSuspended = $subdomain->status === 2;
        if ($wasSuspended) {
            $updateData['status'] = 1;
        }

        $subdomain->update($updateData);

        // 已禁用状态续期后，恢复DNS服务商解析
        if ($wasSuspended) {
            try {
                $this->resumeDnsProviderDomain($subdomain->fresh());
            } catch (\Throwable $e) {
                Log::warning('续期后恢复DNS解析失败', [
                    'subdomain_id' => $subdomain->id,
                    'full_domain' => $subdomain->full_domain,
                    'error' => $e->getMessage(),
                ]);
            }

            // 恢复开通后重新签发受限 API 令牌（内部容错不影响主流程）
            $this->issueSubdomainToken($subdomain->fresh());
        }

        $message = $totalPrice > 0
            ? "续期成功，已扣除 ¥{$totalPrice}（{$years} 年），到期时间：{$newExpired->format('Y-m-d H:i:s')}"
            : "续期成功（{$years} 年），到期时间：{$newExpired->format('Y-m-d H:i:s')}";

        return [
            'subdomain' => $subdomain->fresh(),
            'message' => $message,
        ];
    }

    /**
     * 同步子域名到 DNS 服务商（含 NS 记录 + 域名创建）
     * 步骤：
     * 1. 在主域名下添加 2 条 NS 记录（子域名前缀 → dnspod NS）
     * 2. 在 DNSPod 添加子域名作为独立域名
     */
    public function syncSubdomainToProviderWithNs(Subdomain $subdomain): void
    {
        // deSEC 采用单 zone 模型（子域名为主 zone 下的记录），不走 NS 委派 + 独立域名流程
        if ($this->isDesec($subdomain)) {
            $this->syncSubdomainToProvider($subdomain);

            return;
        }

        $domain = $subdomain->domain;

        // 如果主域名尚未同步到 DNSPod，先同步主域名
        if (!$domain->dns_provider_domain_id) {
            try {
                $provider = DnsProviderFactory::createByName($domain->dns_provider);
                $domainInfo = $provider->getDomainInfo($domain->domain);
                if ($domainInfo) {
                    $domain->update([
                        'dns_provider_domain_id' => $domainInfo['domain_id'],
                        'ns_servers' => !empty($domainInfo['ns_servers']) ? implode(',', $domainInfo['ns_servers']) : null,
                    ]);
                } else {
                    try {
                        $result = $provider->addDomain($domain->domain);
                        $domain->update([
                            'dns_provider_domain_id' => $result['domain_id'],
                            'ns_servers' => !empty($result['ns_servers']) ? implode(',', $result['ns_servers']) : null,
                        ]);
                    } catch (\Throwable $addErr) {
                        // 域名已存在时，再次尝试获取完整信息
                        if (str_contains($addErr->getMessage(), '已在')) {
                            $domainInfo = $provider->getDomainInfo($domain->domain);
                            if ($domainInfo) {
                                $domain->update([
                                    'dns_provider_domain_id' => $domainInfo['domain_id'],
                                    'ns_servers' => !empty($domainInfo['ns_servers']) ? implode(',', $domainInfo['ns_servers']) : null,
                                ]);
                            }
                        } else {
                            throw $addErr;
                        }
                    }
                }
                $domain = $domain->fresh();
            } catch (\Throwable $e) {
                Log::error('同步主域名到DNSPod失败', [
                    'domain' => $domain->domain,
                    'error' => $e->getMessage(),
                ]);
                throw new \RuntimeException('主域名同步到DNS服务商失败: ' . $e->getMessage());
            }
        }

        $provider = DnsProviderFactory::createByName($domain->dns_provider);

        // 从主域名模型读取 NS 服务器，如果为空则动态获取
        $nsServers = $domain->ns_servers ? explode(',', $domain->ns_servers) : [];
        if (empty($nsServers)) {
            try {
                $domainInfo = $provider->getDomainInfo($domain->domain);
                if (!empty($domainInfo['ns_servers'])) {
                    $nsServers = $domainInfo['ns_servers'];
                    $domain->update(['ns_servers' => implode(',', $nsServers)]);
                }
            } catch (\Throwable $e) {
                Log::warning('动态获取NS服务器失败', ['domain' => $domain->domain, 'error' => $e->getMessage()]);
            }
        }
        // 兜底：如果仍无法获取 NS 服务器，记录错误但不阻断流程
        if (empty($nsServers)) {
            Log::error('无法获取主域名的NS服务器', ['domain' => $domain->domain]);
            throw new \RuntimeException('无法获取主域名的DNS服务器，请检查DNS服务商配置');
        }

        // 步骤 1：在主域名下添加 2 条 NS 记录（传递主域名）
        foreach ($nsServers as $ns) {
            try {
                $provider->addRecord(
                    $domain->domain,
                    $subdomain->prefix,
                    'NS',
                    $ns,
                    86400
                );
            } catch (\Throwable $e) {
                Log::warning('添加NS记录失败', [
                    'subdomain' => $subdomain->full_domain,
                    'ns' => $ns,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // 步骤 2：在 DNSPod 添加子域名作为独立域名
        try {
            $result = $provider->addDomain($subdomain->full_domain);
            if (!empty($result['domain_id'])) {
                $subdomain->update(['dns_provider_domain_id' => $result['domain_id']]);
            }
        } catch (\Throwable $e) {
            // 域名已存在时，用 getDomainByName 获取ID
            if (str_contains($e->getMessage(), '已在')) {
                $existingId = $provider->getDomainByName($subdomain->full_domain);
                if ($existingId) {
                    $subdomain->update(['dns_provider_domain_id' => $existingId]);
                }
            } else {
                Log::error('添加子域名到DNSPod失败', [
                    'subdomain' => $subdomain->full_domain,
                    'error' => $e->getMessage(),
                ]);
                throw $e;
            }
        }

        // 检查并修复域名状态：如果非正常状态则启用
        try {
            $status = $provider->getDomainStatus($subdomain->full_domain);
            if (!in_array(strtoupper($status), ['ENABLE', 'NORMAL', 'OK'])) {
                $provider->setDomainStatus($subdomain->full_domain, 'ENABLE');
            }
            $subdomain->update(['dns_provider_status' => 'ENABLE']);
        } catch (\Throwable $e) {
            Log::warning('检查/修复子域名状态失败', [
                'subdomain' => $subdomain->full_domain,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
