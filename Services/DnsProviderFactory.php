<?php

namespace App\Apps\CmsproDomainmanager\Services;

use App\Models\ConfigItem;

/**
 * DNS 服务商工厂
 * 根据配置创建对应的服务商实例
 */
class DnsProviderFactory
{
    /**
     * 获取当前配置的 DNS 服务商实例
     */
    public static function create(): DnsProviderInterface
    {
        $provider = ConfigItem::where('code', 'app_cmspro_domainmanager_dns_provider_type')->value('value') ?? 'dnspod';
        return self::createByName($provider);
    }

    /**
     * 根据指定的服务商类型创建实例
     */
    public static function createByName(string $provider): DnsProviderInterface
    {
        return match ($provider) {
            'dnspod' => self::createDnspod(),
            'desec' => self::createDesec(),
            default => throw new \InvalidArgumentException("不支持的 DNS 服务商: {$provider}"),
        };
    }

    /**
     * 创建 DNSPod 实例（读取配置中的 SecretId/SecretKey）
     */
    private static function createDnspod(): DnspodProvider
    {
        $secretId = ConfigItem::where('code', 'app_cmspro_domainmanager_dnspod_secret_id')->value('value') ?? '';
        $secretKey = ConfigItem::where('code', 'app_cmspro_domainmanager_dnspod_secret_key')->value('value') ?? '';

        if (empty($secretId) || empty($secretKey)) {
            throw new \RuntimeException('DNSPod API 凭证未配置，请在应用设置中填写 SecretId 和 SecretKey');
        }

        return new DnspodProvider($secretId, $secretKey);
    }

    /**
     * 创建 deSEC 实例（读取配置中的 API Token）
     */
    public static function createDesec(): DesecProvider
    {
        $token = ConfigItem::where('code', 'app_cmspro_domainmanager_desec_token')->value('value') ?? '';

        if (empty($token)) {
            throw new \RuntimeException('deSEC API Token 未配置，请在应用设置中填写 deSEC Token');
        }

        return new DesecProvider($token);
    }
}
