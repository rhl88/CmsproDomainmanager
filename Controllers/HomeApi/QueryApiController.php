<?php

namespace App\Apps\CmsproDomainmanager\Controllers\HomeApi;

use App\Apps\CmsproDomainmanager\Models\Domain;
use App\Apps\CmsproDomainmanager\Models\WordLibrary;
use App\Apps\CmsproDomainmanager\Services\DomainManagerService;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;

class QueryApiController extends Controller
{
    private DomainManagerService $domainManager;

    public function __construct(DomainManagerService $domainManager)
    {
        $this->domainManager = $domainManager;
    }

    /**
     * 查询子域名可用性
     * GET /api/domain/query?domain=xxx.bang.fan
     */
    public function query(Request $request)
    {
        $request->validate([
            'domain' => 'required|string|max:255',
        ]);

        $result = $this->domainManager->checkSubdomainAvailability($request->domain);

        return ApiResponse::success($result);
    }

    /**
     * 批量查询子域名可用性（仅前缀，遍历所有已启用主域名）
     * GET /api/domain/batch-query?prefix=abc
     *
     * 用户仅输入前缀（不含主域名后缀）时，遍历所有已启用的主域名，
     * 逐个拼接完整子域名并检查可用性，返回所有结果列表（含可用与不可用）。
     */
    public function batchQuery(Request $request)
    {
        $request->validate([
            'prefix' => 'required|string|max:63',
        ]);

        $prefix = $request->input('prefix');

        // 简单校验前缀合法性：仅允许字母、数字、连字符
        if (!preg_match('/^[a-zA-Z0-9-]+$/', $prefix)) {
            return ApiResponse::error(400, '前缀格式不正确，仅支持字母、数字和连字符');
        }

        $domains = Domain::where('status', 1)
            ->orderBy('domain', 'asc')
            ->get(['id', 'domain']);

        $items = [];
        foreach ($domains as $domain) {
            $fullDomain = $prefix . '.' . $domain->domain;
            $result = $this->domainManager->checkSubdomainAvailability($fullDomain);

            $items[] = [
                'full_domain' => $fullDomain,
                'domain_id' => $domain->id,
                'domain' => $domain->domain,
                'available' => (bool) ($result['available'] ?? false),
                'price' => (float) ($result['price'] ?? 0),
                'is_premium' => !empty($result['is_premium']),
                'reason' => $result['reason'] ?? null,
            ];
        }

        return ApiResponse::success([
            'items' => $items,
            'total' => count($items),
        ]);
    }

    /**
     * Whois 查询
     * GET /api/domain/whois?domain=xxx.bang.fan
     */
    public function whois(Request $request)
    {
        $request->validate([
            'domain' => 'required|string|max:255',
        ]);

        // 尝试获取当前登录用户ID（未登录为null）
        $currentUserId = auth('web')->check() ? auth('web')->id() : null;

        $result = $this->domainManager->getSubdomainWhois($request->domain, $currentUserId);

        return ApiResponse::success($result);
    }

    /**
     * 获取前台年限设置（免费域名注册/续期最大年限）
     * GET /api/domain/settings
     */
    public function settings()
    {
        $freeMaxYears = \App\Models\ConfigItem::where('code', 'app_cmspro_domainmanager_free_max_years')->value('value');
        $freeRenewMaxYears = \App\Models\ConfigItem::where('code', 'app_cmspro_domainmanager_free_renew_max_years')->value('value');

        return ApiResponse::success([
            'free_max_years' => (int) ($freeMaxYears ?? 10),
            'free_renew_max_years' => (int) ($freeRenewMaxYears ?? 10),
        ]);
    }

    /**
     * 获取可申请的主域名列表
     * GET /api/domain/domains
     */
    public function domains()
    {
        $domains = Domain::where('status', 1)
            ->orderBy('domain', 'asc')
            ->get(['id', 'domain', 'description']);

        return ApiResponse::success($domains);
    }

    /**
     * 获取随机子域名示例（用于首页展示）
     * GET /api/domain/suggestions
     *
     * 从词库随机取前缀 + 主域名列表随机组合，返回4个未注册的子域名
     */
    public function suggestions()
    {
        $domains = Domain::where('status', 1)
            ->orderBy('domain', 'asc')
            ->get(['id', 'domain']);

        if ($domains->isEmpty()) {
            return ApiResponse::success([]);
        }

        // 从词库随机取前缀词
        $words = WordLibrary::where('status', 1)
            ->inRandomOrder()
            ->limit(30)
            ->pluck('word')
            ->toArray();

        // 如果词库为空，使用常见前缀兜底
        if (empty($words)) {
            $words = ['blog', 'www', 'api', 'dev', 'test', 'app', 'shop', 'mail', 'docs', 'cdn'];
        }

        $suggestions = [];
        $tried = 0;
        $maxTries = 60;

        // 随机组合前缀+主域名，检查可用性，取4个
        while (count($suggestions) < 4 && $tried < $maxTries) {
            $tried++;
            $prefix = $words[array_rand($words)];
            $domain = $domains->random();
            $fullDomain = $prefix . '.' . $domain->domain;

            // 跳过重复
            if (in_array($fullDomain, array_column($suggestions, 'full_domain'))) {
                continue;
            }

            $result = $this->domainManager->checkSubdomainAvailability($fullDomain);
            if ($result['available'] ?? false) {
                $suggestions[] = [
                    'full_domain' => $fullDomain,
                    'price' => $result['price'] ?? 0,
                    'is_premium' => !empty($result['is_premium']),
                ];
            }
        }

        return ApiResponse::success($suggestions);
    }

    /**
     * 获取推荐域名列表
     * GET /api/domain/recommendations?prefix=a&domain_id=1&page=1&per_page=6
     *
     * 查询某个前缀在其他主域名下是否可用，推荐给用户
     */
    public function recommendations(Request $request)
    {
        $request->validate([
            'prefix' => 'required|string|max:255',
            'domain_id' => 'required|integer|exists:app_cmspro_domainmanager_domains,id',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:50',
        ]);

        $prefix = $request->input('prefix');
        $excludeDomainId = (int) $request->input('domain_id');
        $page = (int) $request->input('page', 1);
        $perPage = (int) $request->input('per_page', 6);

        // 查询其他已启用的主域名
        $otherDomains = Domain::where('status', 1)
            ->where('id', '!=', $excludeDomainId)
            ->orderBy('domain', 'asc')
            ->get(['id', 'domain']);

        // 逐个检查前缀在其他主域名下的可用性
        $allItems = [];
        foreach ($otherDomains as $domain) {
            $fullDomain = $prefix . '.' . $domain->domain;
            $result = $this->domainManager->checkSubdomainAvailability($fullDomain);
            if ($result['available'] ?? false) {
                $allItems[] = [
                    'full_domain' => $fullDomain,
                    'domain_id' => $domain->id,
                    'domain' => $domain->domain,
                    'price' => $result['price'] ?? 0,
                    'is_premium' => !empty($result['is_premium']),
                ];
            }
        }

        // 后端分页
        $total = count($allItems);
        $offset = ($page - 1) * $perPage;
        $items = array_slice($allItems, $offset, $perPage);

        return [
            'code' => 0,
            'message' => 'success',
            'data' => [
                'items' => $items,
                'pagination' => [
                    'total' => $total,
                    'page' => $page,
                    'per_page' => $perPage,
                    'last_page' => (int) ceil($total / $perPage),
                ],
            ],
            'timestamp' => time(),
        ];
    }
}
