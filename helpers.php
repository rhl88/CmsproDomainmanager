<?php

use App\Models\ConfigItem;

if (!function_exists('domainmanager_url')) {
    /**
     * 生成域名管理应用前端 URL
     *
     * 根据访问模式（域名绑定 / 路径前缀）生成对应格式的 URL：
     * - 子域名模式：返回绑定域名的绝对 URL（如 https://domain.example.com/path）
     * - 路径前缀模式：返回带前缀的相对路径（如 /domain/path）
     *
     * @param string $path 相对路径（不含前缀）
     * @return string 完整 URL
     */
    function domainmanager_url(string $path = ''): string
    {
        $codePrefix = 'app_cmspro_domainmanager';

        try {
            $accessMode = ConfigItem::where('code', $codePrefix . '_access_mode')->value('value') ?? 'path';
        } catch (\Throwable $e) {
            $accessMode = 'path';
        }

        if ($accessMode === 'domain') {
            try {
                $domainConfig = ConfigItem::where('code', $codePrefix . '_access_domain')->value('value') ?? '';
            } catch (\Throwable $e) {
                $domainConfig = '';
            }
            $domains = array_filter(array_map('trim', explode(',', $domainConfig)));

            if (!empty($domains)) {
                // 优先使用当前请求匹配的域名，保持用户访问一致性
                $currentHost = request()->getHost();
                $domain = in_array($currentHost, $domains) ? $currentHost : ($domains[0] ?? '');

                if (!empty($domain)) {
                    $scheme = request()->isSecure() ? 'https' : 'http';
                    $base = rtrim("{$scheme}://{$domain}", '/');
                    return $path !== '' ? $base . '/' . ltrim($path, '/') : $base;
                }
            }
        }

        // 路径前缀模式或子域名模式未配置域名时，回退到路径前缀
        try {
            $prefix = ConfigItem::where('code', $codePrefix . '_access_path')->value('value') ?? 'domain';
        } catch (\Throwable $e) {
            $prefix = 'domain';
        }
        $prefix = trim($prefix, '/');
        if (empty($prefix)) {
            $prefix = 'domain';
        }

        $base = '/' . $prefix;
        return $path !== '' ? $base . '/' . ltrim($path, '/') : $base;
    }
}
