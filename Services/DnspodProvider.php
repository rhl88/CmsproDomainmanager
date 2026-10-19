<?php

namespace App\Apps\CmsproDomainmanager\Services;

use Illuminate\Support\Facades\Log;

/**
 * DNSPod API v3.0 适配器（腾讯云 API 3.0）
 * 文档：https://cloud.tencent.com/document/product/1427/56194
 * 签名方法：TC3-HMAC-SHA256
 */
class DnspodProvider implements DnsProviderInterface
{
    private string $secretId;
    private string $secretKey;
    private string $apiBase = 'https://dnspod.tencentcloudapi.com';
    private string $version = '2021-03-23';
    private string $service = 'dnspod';

    public function __construct(string $secretId, string $secretKey)
    {
        $this->secretId = $secretId;
        $this->secretKey = $secretKey;
    }

    /**
     * 在 DNS 服务商侧添加域名
     */
    public function addDomain(string $domain): array
    {
        $response = $this->request('CreateDomain', [
            'Domain' => $domain,
        ]);

        $info = $response['DomainInfo'] ?? [];
        return [
            'domain_id' => (string) ($info['Id'] ?? ''),
            'ns_servers' => $info['GradeNsList'] ?? [],
        ];
    }

    /**
     * 按域名查询在服务商侧的 ID
     * 使用 DescribeDomain 精确查询（比 DescribeDomainList Keyword 搜索更可靠）
     */
    public function getDomainByName(string $domain): ?string
    {
        $info = $this->getDomainInfo($domain);
        return $info ? $info['domain_id'] : null;
    }

    /**
     * 获取域名完整信息（含 NS 服务器）
     * 调用 DescribeDomain 获取域名等级对应的 NS 服务器
     */
    public function getDomainInfo(string $domain): ?array
    {
        try {
            $response = $this->request('DescribeDomain', [
                'Domain' => $domain,
            ]);
            $domainInfo = $response['DomainInfo'] ?? [];

            // DNSPod v3.0 DescribeDomain 返回的字段名为 DomainId（非 Id）
            $domainId = $domainInfo['DomainId'] ?? $domainInfo['Id'] ?? null;
            if (empty($domainId)) {
                return null;
            }

            return [
                'domain_id' => (string) $domainId,
                'ns_servers' => $domainInfo['GradeNsList'] ?? [],
                'grade' => $domainInfo['Grade'] ?? '',
                'status' => $domainInfo['Status'] ?? 'ENABLE',
            ];
        } catch (\Throwable $e) {
            // DescribeDomain 找不到域名会报 DomainNotExist 错误
            return null;
        }
    }

    /**
     * 从 DNS 服务商侧删除域名
     */
    public function deleteDomain(string $domain): bool
    {
        $this->request('DeleteDomain', [
            'Domain' => $domain,
        ]);
        return true;
    }

    /**
     * 获取域名在服务商侧的 DNS 记录列表
     */
    public function getRecords(string $domain, ?string $subdomain = null): array
    {
        $params = [
            'Domain' => $domain,
        ];

        $response = $this->request('DescribeRecordList', $params);

        $records = [];
        foreach ($response['RecordList'] ?? [] as $item) {
            $recordName = $item['Name'] ?? '';
            // 如果指定了子域名前缀，则过滤
            if ($subdomain !== null && $recordName !== $subdomain) {
                continue;
            }
            $records[] = [
                'record_id' => (string) ($item['RecordId'] ?? ''),
                'record_type' => $item['Type'] ?? '',
                'name' => $recordName,
                'value' => $item['Value'] ?? '',
                'ttl' => $item['TTL'] ?? 600,
                'priority' => $item['MX'] ?? 0,
            ];
        }
        return ['records' => $records];
    }

    /**
     * 添加 DNS 记录
     */
    public function addRecord(string $domain, string $subdomain, string $type, string $value, int $ttl = 600, ?int $priority = null): array
    {
        $params = [
            'Domain' => $domain,
            'SubDomain' => $subdomain,
            'RecordType' => $type,
            'RecordLine' => '默认',
            'Value' => $value,
            'TTL' => $ttl,
        ];

        // MX 记录需要 MX 参数
        if ($type === 'MX') {
            $params['MX'] = $priority !== null && $priority > 0 ? $priority : 10;
        }

        $response = $this->request('CreateRecord', $params);

        return [
            'record_id' => (string) ($response['RecordId'] ?? ''),
        ];
    }

    /**
     * 更新 DNS 记录
     * currentValue/currentPriority 对 DNSPod 无意义（每条记录有独立 RecordId），仅为兼容接口签名
     */
    public function updateRecord(string $domain, string $recordId, string $subdomain, string $type, string $value, int $ttl = 600, ?int $priority = null, ?string $currentValue = null, ?int $currentPriority = null): bool
    {
        $params = [
            'Domain' => $domain,
            'RecordId' => (int) $recordId,
            'SubDomain' => $subdomain,
            'RecordType' => $type,
            'RecordLine' => '默认',
            'Value' => $value,
            'TTL' => $ttl,
        ];

        if ($type === 'MX') {
            $params['MX'] = $priority !== null && $priority > 0 ? $priority : 10;
        }

        $this->request('ModifyRecord', $params);
        return true;
    }

    /**
     * 删除 DNS 记录
     * currentValue/priority 对 DNSPod 无意义（每条记录有独立 RecordId），仅为兼容接口签名
     */
    public function deleteRecord(string $domain, string $recordId, ?string $currentValue = null, ?int $priority = null): bool
    {
        $this->request('DeleteRecord', [
            'Domain' => $domain,
            'RecordId' => (int) $recordId,
        ]);
        return true;
    }

    /**
     * 修改域名 DNS 服务器
     * 注意：DNSPod API v3 没有直接的修改 NS 接口，需要通过域名注册商修改
     */
    public function changeNameServers(string $domainId, array $nameServers): bool
    {
        Log::warning('DNSPod API v3 不支持直接修改 NS 服务器，需要到域名注册商处修改', [
            'domain_id' => $domainId,
            'ns_list' => $nameServers,
        ]);
        return false;
    }

    /**
     * 验证 DNS 服务商配置是否有效
     */
    public function validateCredentials(): bool
    {
        try {
            $response = $this->request('DescribeUserDetail', []);
            return !empty($response);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * 发送 API 请求（TC3-HMAC-SHA256 签名）
     */
    private function request(string $action, array $params): array
    {
        $timestamp = time();
        $date = gmdate('Y-m-d', $timestamp);
        $payload = empty($params) ? '{}' : json_encode($params);

        // 计算签名
        $authorization = $this->calculateAuthorization($action, $timestamp, $date, $payload);

        // 构建请求头
        $headers = [
            'Content-Type: application/json; charset=utf-8',
            'Host: ' . parse_url($this->apiBase, PHP_URL_HOST),
            'X-TC-Action: ' . $action,
            'X-TC-Version: ' . $this->version,
            'X-TC-Timestamp: ' . $timestamp,
            'Authorization: ' . $authorization,
        ];

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $this->apiBase);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            throw new \RuntimeException('DNSPod API 请求失败：' . $error);
        }

        $result = json_decode($response, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \RuntimeException('DNSPod API 响应解析失败');
        }

        // 检查错误
        if (!empty($result['Response']['Error'])) {
            $error = $result['Response']['Error'];
            throw new \RuntimeException('DNSPod API 错误：' . ($error['Message'] ?? $error['Code'] ?? '未知错误'));
        }

        return $result['Response'] ?? [];
    }

    /**
     * 计算 TC3-HMAC-SHA256 签名
     */
    private function calculateAuthorization(string $action, int $timestamp, string $date, string $payload): string
    {
        $algorithm = 'TC3-HMAC-SHA256';
        $host = parse_url($this->apiBase, PHP_URL_HOST);
        $canonicalHeaders = "content-type:application/json; charset=utf-8\nhost:{$host}\nx-tc-action:" . strtolower($action) . "\n";
        $signedHeaders = 'content-type;host;x-tc-action';

        // 步骤 1：拼接规范请求串
        $canonicalRequest = "POST\n/\n\n{$canonicalHeaders}\n{$signedHeaders}\n" . $this->sha256Hex($payload);

        // 步骤 2：拼接待签名字符串
        $credentialScope = "{$date}/{$this->service}/tc3_request";
        $hashedCanonicalRequest = $this->sha256Hex($canonicalRequest);
        $stringToSign = "{$algorithm}\n{$timestamp}\n{$credentialScope}\n{$hashedCanonicalRequest}";

        // 步骤 3：计算签名
        $secretDate = hash_hmac('sha256', $date, 'TC3' . $this->secretKey, true);
        $secretService = hash_hmac('sha256', $this->service, $secretDate, true);
        $secretSigning = hash_hmac('sha256', 'tc3_request', $secretService, true);
        $signature = bin2hex(hash_hmac('sha256', $stringToSign, $secretSigning, true));

        // 步骤 4：拼接 Authorization
        return "{$algorithm} Credential={$this->secretId}/{$credentialScope}, SignedHeaders={$signedHeaders}, Signature={$signature}";
    }

    /**
     * 获取域名在服务商侧的状态
     */
    public function getDomainStatus(string $domain): string
    {
        $response = $this->request('DescribeDomain', ['Domain' => $domain]);
        return $response['DomainInfo']['Status'] ?? 'ENABLE';
    }

    /**
     * 设置域名在服务商侧的状态
     */
    public function setDomainStatus(string $domain, string $status): bool
    {
        $this->request('ModifyDomainStatus', ['Domain' => $domain, 'Status' => $status]);
        return true;
    }

    /**
     * SHA256 哈希并转十六进制小写
     */
    private function sha256Hex(string $data): string
    {
        return hash('sha256', $data);
    }
}
