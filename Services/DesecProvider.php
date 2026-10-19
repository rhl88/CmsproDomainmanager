<?php

namespace App\Apps\CmsproDomainmanager\Services;

use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;

/**
 * deSEC DNS 服务商适配器
 * 文档：https://desec.readthedocs.io/en/latest/
 * 认证方式：Authorization: Token {token}
 *
 * deSEC 数据模型与 DNSPod 的关键差异：
 * - 记录以 RRset 为单位聚合：同 subname + type 的所有记录值合并在一个 RRset 的 records 数组中。
 *   本适配器将每条记录值拍平为独立条目，记录标识（record_id）统一为 "{subname}/{type}"，
 *   其中 apex 域名记录的 subname 用 "@" 表示（RRset 的 subname 字段中 apex 为空字符串）；
 * - 记录值使用 presentation 格式：TXT 需双引号包裹，CNAME/NS/MX/SRV 的域名值需尾部点，
 *   MX 值格式为 "{priority} {域名.}"，由 formatValue() 统一转换；
 * - TTL 下限为域名的 minimum_ttl（通常 3600）、上限 86400，超出范围会被钳制；
 * - 不提供域名暂停/启用 API：DISABLE 通过清空 zone 内非 NS 记录实现，
 *   ENABLE 为空操作，记录恢复由调用方在启用后重新同步记录完成。
 */
class DesecProvider implements DnsProviderInterface
{
    /** deSEC 官方 NS 服务器 */
    private const DESEC_NS_SERVERS = ['ns1.desec.io', 'ns2.desec.io'];

    /** 默认最小 TTL（域名 minimum_ttl 获取失败时的兜底值） */
    private const DEFAULT_MIN_TTL = 3600;

    /** TTL 上限（deSEC 允许的最大值） */
    private const MAX_TTL = 86400;

    private string $apiBase = 'https://desec.io/api/v1/';

    private string $token;

    /** @var array<string, int> 域名 → minimum_ttl 缓存 */
    private array $minimumTtlCache = [];

    public function __construct(string $token)
    {
        $this->token = $token;
    }

    /**
     * 在 deSEC 侧添加域名
     */
    public function addDomain(string $domain): array
    {
        [$code, $body] = $this->request('POST', 'domains/', ['name' => $domain]);

        if ($code === 201) {
            $this->cacheMinimumTtl($domain, $body['minimum_ttl'] ?? null);

            return [
                'domain_id' => $domain,
                'ns_servers' => self::DESEC_NS_SERVERS,
            ];
        }

        if ($code === 400) {
            // 错误消息包含"已在"，兼容调用方对"域名已存在"的回退判断逻辑
            throw new RuntimeException("域名 {$domain} 已在 deSEC 中存在或不可用：" . $this->extractDetail($body));
        }

        throw new RuntimeException("deSEC 添加域名 {$domain} 失败（HTTP {$code}）：" . $this->extractDetail($body));
    }

    /**
     * 按域名查询在 deSEC 侧的标识（deSEC 以域名本身为标识，无数字 ID）
     */
    public function getDomainByName(string $domain): ?string
    {
        return $this->getDomainInfo($domain) !== null ? $domain : null;
    }

    /**
     * 获取域名完整信息（含 NS 服务器）
     */
    public function getDomainInfo(string $domain): ?array
    {
        [$code, $body] = $this->request('GET', "domains/{$domain}/");

        if ($code === 404) {
            return null;
        }

        if ($code !== 200) {
            throw new RuntimeException("deSEC 查询域名 {$domain} 失败（HTTP {$code}）：" . $this->extractDetail($body));
        }

        $this->cacheMinimumTtl($domain, $body['minimum_ttl'] ?? null);

        return [
            'domain_id' => $domain,
            'ns_servers' => self::DESEC_NS_SERVERS,
            'grade' => '',
            'status' => 'ENABLE',
        ];
    }

    /**
     * 从 deSEC 侧删除域名
     */
    public function deleteDomain(string $domain): bool
    {
        [$code, $body] = $this->request('DELETE', "domains/{$domain}/");

        if (in_array($code, [204, 404], true)) {
            return true;
        }

        throw new RuntimeException("deSEC 删除域名 {$domain} 失败（HTTP {$code}）：" . $this->extractDetail($body));
    }

    /**
     * 获取域名在 deSEC 侧的 DNS 记录列表（RRset 拍平为每值一条目）
     */
    public function getRecords(string $domain, ?string $subdomain = null): array
    {
        [$code, $body] = $this->request('GET', "domains/{$domain}/rrsets/");

        if ($code !== 200) {
            throw new RuntimeException("deSEC 查询记录列表失败（HTTP {$code}）：" . $this->extractDetail($body));
        }

        $filterSubname = $subdomain !== null ? $this->toSubname($subdomain) : null;
        $records = [];

        foreach ($body as $rrset) {
            $subname = $rrset['subname'] ?? '';
            $type = $rrset['type'] ?? '';

            if ($filterSubname !== null && $subname !== $filterSubname) {
                continue;
            }

            foreach ($rrset['records'] ?? [] as $value) {
                $records[] = [
                    'record_id' => $this->toUrlSubname($subname) . '/' . $type,
                    'record_type' => $type,
                    'name' => $subname === '' ? '@' : $subname,
                    'value' => $value,
                    'ttl' => $rrset['ttl'] ?? self::DEFAULT_MIN_TTL,
                    'priority' => $type === 'MX' ? $this->parseMxPriority((string) $value) : 0,
                ];
            }
        }

        return ['records' => $records];
    }

    /**
     * 添加 DNS 记录（追加语义：RRset 已存在时向 records 数组追加该值，幂等）
     */
    public function addRecord(string $domain, string $subdomain, string $type, string $value, int $ttl = 600, ?int $priority = null): array
    {
        $subname = $this->toSubname($subdomain);
        $urlSubname = $this->toUrlSubname($subname);
        $formatted = $this->formatValue($type, $value, $priority);
        $clampedTtl = $this->clampTtl($domain, $ttl);
        $recordId = "{$urlSubname}/{$type}";

        // 查询该 subname + type 的 RRset 是否已存在
        [$code, $body] = $this->request('GET', "domains/{$domain}/rrsets/{$urlSubname}/{$type}/");

        if ($code === 200) {
            $existing = $body['records'] ?? [];

            if (in_array($formatted, $existing, true)) {
                // 幂等：该值已存在于 RRset 中
                return ['record_id' => $recordId];
            }

            $existing[] = $formatted;
            $this->putRrset($domain, $urlSubname, $type, $existing, $clampedTtl);

            return ['record_id' => $recordId];
        }

        if ($code === 404) {
            // RRset 不存在，批量创建
            $this->createRrsets($domain, [[
                'subname' => $subname,
                'type' => $type,
                'records' => [$formatted],
                'ttl' => $clampedTtl,
            ]]);

            return ['record_id' => $recordId];
        }

        throw new RuntimeException("deSEC 查询记录失败（HTTP {$code}）：" . $this->extractDetail($body));
    }

    /**
     * 更新 DNS 记录（值级替换：从 RRset 的 records 数组中移除原值并写入新值）
     * 记录位置（subname/type）变更时，先移除旧位置的值，再在新位置添加
     */
    public function updateRecord(string $domain, string $recordId, string $subdomain, string $type, string $value, int $ttl = 600, ?int $priority = null, ?string $currentValue = null, ?int $currentPriority = null): bool
    {
        [$oldUrlSubname, $oldType] = $this->parseRecordId($recordId);
        $newSubname = $this->toSubname($subdomain);
        $newUrlSubname = $this->toUrlSubname($newSubname);

        // 记录位置变更：先移除旧位置的旧值，再在新位置添加新值
        if ($oldUrlSubname !== $newUrlSubname || $oldType !== $type) {
            $this->removeOldRecord($domain, $oldUrlSubname, $oldType, $currentValue, $currentPriority);
            $this->addRecord($domain, $subdomain, $type, $value, $ttl, $priority);

            return true;
        }

        $formatted = $this->formatValue($type, $value, $priority);
        $clampedTtl = $this->clampTtl($domain, $ttl);
        $oldFormatted = ($currentValue !== null && $currentValue !== '')
            ? $this->formatValue($type, $currentValue, $currentPriority)
            : null;

        [$code, $body] = $this->request('GET', "domains/{$domain}/rrsets/{$newUrlSubname}/{$type}/");

        if ($code === 404) {
            // RRset 不存在（如暂停清空后恢复），直接重建
            $this->createRrsets($domain, [[
                'subname' => $newSubname,
                'type' => $type,
                'records' => [$formatted],
                'ttl' => $clampedTtl,
            ]]);

            return true;
        }

        if ($code !== 200) {
            throw new RuntimeException("deSEC 查询记录失败（HTTP {$code}）：" . $this->extractDetail($body));
        }

        $records = $body['records'] ?? [];

        // 从 RRset 中移除旧值（值级替换）
        if ($oldFormatted !== null) {
            $records = array_values(array_filter($records, fn (string $item): bool => $item !== $oldFormatted));
        }

        // 追加新值（去重）
        if (!in_array($formatted, $records, true)) {
            $records[] = $formatted;
        }

        $this->putRrset($domain, $newUrlSubname, $type, $records, $clampedTtl);

        return true;
    }

    /**
     * 删除 DNS 记录
     * 提供原记录值时执行值级删除（仅从 RRset 中移除该值）；未提供时删除整个 RRset
     */
    public function deleteRecord(string $domain, string $recordId, ?string $currentValue = null, ?int $priority = null): bool
    {
        [$urlSubname, $type] = $this->parseRecordId($recordId);

        if ($currentValue !== null && $currentValue !== '') {
            $this->removeRecordValue($domain, $urlSubname, $type, $this->formatValue($type, $currentValue, $priority));

            return true;
        }

        // 未提供原值：删除整个 RRset
        [$code, $body] = $this->request('DELETE', "domains/{$domain}/rrsets/{$urlSubname}/{$type}/");

        if (in_array($code, [204, 404], true)) {
            return true;
        }

        throw new RuntimeException("deSEC 删除记录失败（HTTP {$code}）：" . $this->extractDetail($body));
    }

    /**
     * 修改域名 DNS 服务器
     * deSEC 的 NS 服务器固定为 ns1/ns2.desec.io，不支持修改
     */
    public function changeNameServers(string $domainId, array $nameServers): bool
    {
        Log::warning('deSEC 不支持修改 NS 服务器（固定为 ns1/ns2.desec.io）', [
            'domain_id' => $domainId,
            'ns_list' => $nameServers,
        ]);

        return false;
    }

    /**
     * 获取域名在服务商侧的状态
     * deSEC 无域名状态 API，基于记录存在性判断：存在非 NS 且有记录的 RRset 视为 ENABLE
     */
    public function getDomainStatus(string $domain): string
    {
        [$code, $body] = $this->request('GET', "domains/{$domain}/rrsets/");

        if ($code !== 200) {
            throw new RuntimeException("deSEC 查询记录列表失败（HTTP {$code}）：" . $this->extractDetail($body));
        }

        foreach ($body as $rrset) {
            if (($rrset['type'] ?? '') !== 'NS' && !empty($rrset['records'])) {
                return 'ENABLE';
            }
        }

        return 'DISABLE';
    }

    /**
     * 设置域名在服务商侧的状态
     * DISABLE：清空 zone 内除 NS 外的所有记录（保留 NS 委派结构）
     * ENABLE：空操作（deSEC 无状态 API，记录恢复由调用方重新同步记录完成）
     */
    public function setDomainStatus(string $domain, string $status): bool
    {
        if ($status === 'ENABLE') {
            return true;
        }

        if ($status !== 'DISABLE') {
            return false;
        }

        [$code, $body] = $this->request('GET', "domains/{$domain}/rrsets/");

        if ($code !== 200) {
            throw new RuntimeException("deSEC 查询记录列表失败（HTTP {$code}）：" . $this->extractDetail($body));
        }

        foreach ($body as $rrset) {
            $type = $rrset['type'] ?? '';

            if ($type === 'NS') {
                continue;
            }

            $urlSubname = $this->toUrlSubname($rrset['subname'] ?? '');
            [$delCode, $delBody] = $this->request('DELETE', "domains/{$domain}/rrsets/{$urlSubname}/{$type}/");

            if (!in_array($delCode, [204, 404], true)) {
                throw new RuntimeException("deSEC 暂停域名时删除记录失败（HTTP {$delCode}）：{$urlSubname}/{$type} " . $this->extractDetail($delBody));
            }
        }

        return true;
    }

    /**
     * 验证 deSEC 配置是否有效（Token 能否正常访问域名列表）
     */
    public function validateCredentials(): bool
    {
        try {
            [$code] = $this->request('GET', 'domains/');

            return $code === 200;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * 创建受限令牌（仅返回令牌主体，密钥仅本次返回）
     *
     * @param string $name 令牌名称（最长 178 字符）
     * @return array{id: string, token: string} [令牌ID, 令牌密钥]
     * @throws RuntimeException 创建失败时抛出
     */
    public function createToken(string $name): array
    {
        [$httpCode, $decoded] = $this->request('POST', 'auth/tokens/', ['name' => $name]);

        if ($httpCode !== 201) {
            throw new RuntimeException('deSEC 创建令牌失败：' . $this->extractDetail($decoded));
        }

        $tokenId = (string) ($decoded['id'] ?? '');
        $secret = (string) ($decoded['token'] ?? '');

        if ($tokenId === '' || $secret === '') {
            throw new RuntimeException('deSEC 创建令牌响应缺少 id 或 token 字段');
        }

        return ['id' => $tokenId, 'token' => $secret];
    }

    /**
     * 为令牌创建 RRset 访问策略
     *
     * 注意：deSEC 要求先创建一条默认策略（全部传 null）后，才能创建具体策略。
     *
     * @param string $tokenId 令牌ID
     * @param string|null $domain 主域名（null 表示不限定）
     * @param string|null $subname 子域名前缀（null 表示不限定）
     * @param string|null $type 记录类型（null 表示不限定）
     * @param bool $permWrite 是否允许写操作
     * @throws RuntimeException 创建失败时抛出
     */
    public function createTokenPolicy(
        string $tokenId,
        ?string $domain,
        ?string $subname,
        ?string $type,
        bool $permWrite
    ): void {
        $body = [
            'domain' => $domain,
            'subname' => $subname,
            'type' => $type,
            'perm_write' => $permWrite,
        ];

        [$httpCode, $decoded] = $this->request('POST', 'auth/tokens/' . $tokenId . '/policies/rrsets/', $body);

        if ($httpCode !== 201) {
            throw new RuntimeException('deSEC 创建令牌策略失败：' . $this->extractDetail($decoded));
        }
    }

    /**
     * 删除令牌（幂等：204 或 404 均视为成功）
     *
     * @param string $tokenId 令牌ID
     * @return bool 是否成功
     */
    public function deleteToken(string $tokenId): bool
    {
        try {
            [$httpCode] = $this->request('DELETE', 'auth/tokens/' . $tokenId . '/');

            return $httpCode === 204 || $httpCode === 404;
        } catch (\Throwable $e) {
            Log::warning('deSEC 删除令牌失败', [
                'token_id' => $tokenId,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * 校验当前 Token 是否具备令牌管理权限（perm_manage_tokens）
     *
     * @return bool 是否具备
     */
    public function hasTokenManagePermission(): bool
    {
        try {
            [$httpCode] = $this->request('GET', 'auth/tokens/');

            return $httpCode === 200;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * 发送 deSEC API 请求
     *
     * @param string $method HTTP 方法（GET/POST/PUT/DELETE）
     * @param string $path 相对 apiBase 的路径（如 domains/example.com/rrsets/）
     * @param array|null $body JSON 请求体，null 表示无请求体
     * @return array{0: int, 1: array} [HTTP 状态码, 响应体（JSON 解码结果，非 JSON 响应为空数组）]
     */
    private function request(string $method, string $path, ?array $body = null): array
    {
        $payload = $body !== null ? json_encode($body) : null;

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $this->apiBase . $path);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Authorization: Token ' . $this->token,
        ]);

        if ($payload !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        }

        $response = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($response === false || $error !== '') {
            throw new RuntimeException('deSEC API 请求失败：' . $error);
        }

        $decoded = json_decode((string) $response, true);

        return [$httpCode, is_array($decoded) ? $decoded : []];
    }

    /**
     * 批量创建 RRset（POST /domains/{domain}/rrsets/）
     *
     * @param array<int, array> $rrsets RRset 数组，每项含 subname/type/records/ttl
     */
    private function createRrsets(string $domain, array $rrsets): void
    {
        [$code, $body] = $this->request('POST', "domains/{$domain}/rrsets/", $rrsets);

        if ($code !== 201) {
            throw new RuntimeException("deSEC 创建记录失败（HTTP {$code}）：" . $this->extractDetail($body));
        }
    }

    /**
     * 整体更新单个 RRset 的记录值（PUT /domains/{domain}/rrsets/{subname}/{type}/）
     *
     * @param array<int, string> $records presentation 格式的记录值数组
     */
    private function putRrset(string $domain, string $urlSubname, string $type, array $records, int $ttl): void
    {
        [$code, $body] = $this->request('PUT', "domains/{$domain}/rrsets/{$urlSubname}/{$type}/", [
            'records' => array_values($records),
            'ttl' => $ttl,
        ]);

        if ($code !== 200) {
            throw new RuntimeException("deSEC 更新记录失败（HTTP {$code}）：{$urlSubname}/{$type} " . $this->extractDetail($body));
        }
    }

    /**
     * 从 RRset 中移除指定记录值（值级删除）
     * 移除后值为空时删除整个 RRset；该值不存在或 RRset 不存在时幂等返回
     */
    private function removeRecordValue(string $domain, string $urlSubname, string $type, string $formattedValue): void
    {
        [$code, $body] = $this->request('GET', "domains/{$domain}/rrsets/{$urlSubname}/{$type}/");

        if ($code === 404) {
            // 幂等：RRset 已不存在
            return;
        }

        if ($code !== 200) {
            throw new RuntimeException("deSEC 查询记录失败（HTTP {$code}）：" . $this->extractDetail($body));
        }

        $records = $body['records'] ?? [];
        $remaining = array_values(array_filter($records, fn (string $item): bool => $item !== $formattedValue));

        if (count($remaining) === count($records)) {
            // 幂等：该值不存在于 RRset 中
            return;
        }

        if ($remaining === []) {
            // RRset 值已清空，删除整个 RRset
            [$delCode, $delBody] = $this->request('DELETE', "domains/{$domain}/rrsets/{$urlSubname}/{$type}/");

            if (!in_array($delCode, [204, 404], true)) {
                throw new RuntimeException("deSEC 删除记录失败（HTTP {$delCode}）：{$urlSubname}/{$type} " . $this->extractDetail($delBody));
            }

            return;
        }

        $this->putRrset($domain, $urlSubname, $type, $remaining, $body['ttl'] ?? self::DEFAULT_MIN_TTL);
    }

    /**
     * 移除旧位置的记录值（记录位置变更时使用）
     * 提供原记录值时精确移除；未提供时仅当旧 RRset 不超过一条值的情况下整体删除
     */
    private function removeOldRecord(string $domain, string $urlSubname, string $type, ?string $currentValue, ?int $currentPriority): void
    {
        if ($currentValue !== null && $currentValue !== '') {
            $this->removeRecordValue($domain, $urlSubname, $type, $this->formatValue($type, $currentValue, $currentPriority));

            return;
        }

        [$code, $body] = $this->request('GET', "domains/{$domain}/rrsets/{$urlSubname}/{$type}/");

        if ($code === 404) {
            return;
        }

        if ($code !== 200) {
            throw new RuntimeException("deSEC 查询记录失败（HTTP {$code}）：" . $this->extractDetail($body));
        }

        if (count($body['records'] ?? []) > 1) {
            throw new RuntimeException("deSEC 记录 {$urlSubname}/{$type} 存在多条值，需要提供原记录值以精确移除");
        }

        [$delCode, $delBody] = $this->request('DELETE', "domains/{$domain}/rrsets/{$urlSubname}/{$type}/");

        if (!in_array($delCode, [204, 404], true)) {
            throw new RuntimeException("deSEC 删除记录失败（HTTP {$delCode}）：{$urlSubname}/{$type} " . $this->extractDetail($delBody));
        }
    }

    /**
     * 将记录值转换为 deSEC 要求的 presentation 格式
     * - TXT：双引号包裹，内嵌双引号转义
     * - CNAME/NS/SRV：域名值补尾部点
     * - MX：格式为 "{priority} {域名.}"
     */
    private function formatValue(string $type, string $value, ?int $priority = null): string
    {
        $value = trim($value);

        switch (strtoupper($type)) {
            case 'TXT':
                if (strlen($value) >= 2 && $value[0] === '"' && substr($value, -1) === '"') {
                    return $value;
                }

                return '"' . str_replace('"', '\\"', $value) . '"';
            case 'CNAME':
            case 'NS':
            case 'SRV':
                return $this->ensureTrailingDot($value);
            case 'MX':
                $mxPriority = ($priority !== null && $priority > 0) ? $priority : 10;

                return $mxPriority . ' ' . $this->ensureTrailingDot($value);
            default:
                return $value;
        }
    }

    /**
     * 域名值补尾部点（DNS presentation 格式要求）
     */
    private function ensureTrailingDot(string $value): string
    {
        return str_ends_with($value, '.') ? $value : $value . '.';
    }

    /**
     * 从 MX 记录值中解析优先级（格式 "10 mail.example.com."）
     */
    private function parseMxPriority(string $value): int
    {
        $parts = explode(' ', trim($value), 2);

        return is_numeric($parts[0]) ? (int) $parts[0] : 0;
    }

    /**
     * 子域名前缀转 deSEC subname（'@' 表示 apex 域名，对应空字符串）
     */
    private function toSubname(string $subdomain): string
    {
        return $subdomain === '@' ? '' : $subdomain;
    }

    /**
     * subname 转 URL 路径表示（空字符串对应 '@'）
     */
    private function toUrlSubname(string $subname): string
    {
        return $subname === '' ? '@' : $subname;
    }

    /**
     * 解析记录标识 "{subname}/{type}" 为 [URL subname, 记录类型]
     *
     * @return array{0: string, 1: string}
     */
    private function parseRecordId(string $recordId): array
    {
        if (!str_contains($recordId, '/')) {
            throw new InvalidArgumentException("deSEC 记录标识格式非法：{$recordId}（应为 {{subname}}/{{type}}）");
        }

        [$urlSubname, $type] = explode('/', $recordId, 2);

        return [$urlSubname, strtoupper($type)];
    }

    /**
     * 钳制 TTL 到 deSEC 允许的范围：[域名 minimum_ttl, 86400]
     */
    private function clampTtl(string $domain, int $ttl): int
    {
        $minimumTtl = $this->minimumTtlCache[$domain] ?? $this->fetchMinimumTtl($domain);

        return max($minimumTtl, min($ttl, self::MAX_TTL));
    }

    /**
     * 获取域名的 minimum_ttl（缓存未命中时查询域名信息，失败时使用默认下限）
     */
    private function fetchMinimumTtl(string $domain): int
    {
        try {
            [$code, $body] = $this->request('GET', "domains/{$domain}/");

            if ($code === 200 && isset($body['minimum_ttl']) && (int) $body['minimum_ttl'] > 0) {
                return $this->minimumTtlCache[$domain] = (int) $body['minimum_ttl'];
            }
        } catch (\Throwable) {
            // 查询失败时使用默认下限兜底
        }

        return $this->minimumTtlCache[$domain] = self::DEFAULT_MIN_TTL;
    }

    /**
     * 缓存域名的 minimum_ttl
     */
    private function cacheMinimumTtl(string $domain, mixed $minimumTtl): void
    {
        if (is_numeric($minimumTtl) && (int) $minimumTtl > 0) {
            $this->minimumTtlCache[$domain] = (int) $minimumTtl;
        }
    }

    /**
     * 提取 deSEC 错误响应中的详细信息
     */
    private function extractDetail(array $body): string
    {
        if (isset($body['detail']) && is_string($body['detail'])) {
            return $body['detail'];
        }

        $encoded = json_encode($body, JSON_UNESCAPED_UNICODE);

        return ($encoded === false || $encoded === '[]' || $encoded === '{}') ? '未知错误' : $encoded;
    }
}
