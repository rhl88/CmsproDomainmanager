<?php

namespace App\Apps\CmsproDomainmanager\Services;

/**
 * DNS 服务商适配器接口
 * 所有 DNS 服务商必须实现此接口
 */
interface DnsProviderInterface
{
    /**
     * 在 DNS 服务商侧添加域名
     * @param string $domain 主域名
     * @return array ['domain_id' => '服务商侧的域名ID', 'ns_servers' => ['ns1...', 'ns2...']]
     */
    public function addDomain(string $domain): array;

    /**
     * 按域名查询在服务商侧的 ID
     * @param string $domain 主域名
     * @return string|null 域名ID，未找到返回 null
     */
    public function getDomainByName(string $domain): ?string;

    /**
     * 获取域名完整信息（含 NS 服务器）
     * @param string $domain 域名
     * @return array|null ['domain_id' => string, 'ns_servers' => string[], 'grade' => string, 'status' => string]，未找到返回 null
     */
    public function getDomainInfo(string $domain): ?array;

    /**
     * 从 DNS 服务商侧删除域名
     * @param string $domain 域名（如 sub.example.com）
     */
    public function deleteDomain(string $domain): bool;

    /**
     * 获取域名在服务商侧的 DNS 记录列表
     * @param string $domain 域名（如 example.com）
     * @param string|null $subdomain 子域名前缀，null 表示全部
     * @return array ['records' => [['record_id', 'record_type', 'name', 'value', 'ttl', 'priority']]]
     */
    public function getRecords(string $domain, ?string $subdomain = null): array;

    /**
     * 添加 DNS 记录
     * @param string $domain 域名（如 example.com）
     * @param string $subdomain 子域名前缀
     * @param string $type 记录类型（A/AAAA/CNAME/MX/TXT/NS/SRV）
     * @param string $value 记录值
     * @param int $ttl TTL
     * @param int|null $priority 优先级
     * @return array ['record_id' => '服务商侧的记录ID']
     */
    public function addRecord(string $domain, string $subdomain, string $type, string $value, int $ttl = 600, ?int $priority = null): array;

    /**
     * 更新 DNS 记录
     * @param string $domain 域名（如 example.com）
     * @param string $recordId 服务商侧的记录ID
     * @param string $subdomain 子域名前缀
     * @param string $type 记录类型
     * @param string $value 记录值
     * @param int $ttl TTL
     * @param int|null $priority 优先级
     * @param string|null $currentValue 更新前的原记录值（RRset 聚合类服务商如 deSEC 用于值级替换）
     * @param int|null $currentPriority 更新前的原优先级
     */
    public function updateRecord(string $domain, string $recordId, string $subdomain, string $type, string $value, int $ttl = 600, ?int $priority = null, ?string $currentValue = null, ?int $currentPriority = null): bool;

    /**
     * 删除 DNS 记录
     * @param string $domain 域名（如 example.com）
     * @param string $recordId 服务商侧的记录ID
     * @param string|null $currentValue 原记录值（RRset 聚合类服务商如 deSEC 用于值级删除；null 时删除整个记录组）
     * @param int|null $priority 原记录优先级（MX 值级删除时使用）
     */
    public function deleteRecord(string $domain, string $recordId, ?string $currentValue = null, ?int $priority = null): bool;

    /**
     * 修改域名 DNS 服务器
     * @param string $domainId 服务商侧的域名ID
     * @param array $nameServers DNS 服务器列表
     */
    public function changeNameServers(string $domainId, array $nameServers): bool;

    /**
     * 获取域名在服务商侧的状态
     * @param string $domain 域名（如 example.com）
     * @return string 状态值（如 ENABLE/DISABLE/PAUSE 等）
     */
    public function getDomainStatus(string $domain): string;

    /**
     * 设置域名在服务商侧的状态
     * @param string $domain 域名（如 example.com）
     * @param string $status 状态值（如 ENABLE/DISABLE）
     * @return bool
     */
    public function setDomainStatus(string $domain, string $status): bool;

    /**
     * 验证 DNS 服务商配置是否有效
     */
    public function validateCredentials(): bool;
}
