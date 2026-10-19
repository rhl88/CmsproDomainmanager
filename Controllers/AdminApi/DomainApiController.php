<?php

namespace App\Apps\CmsproDomainmanager\Controllers\AdminApi;

use App\Apps\CmsproDomainmanager\Models\Domain;
use App\Apps\CmsproDomainmanager\Services\DnsProviderFactory;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;

class DomainApiController extends Controller
{
    public function index(Request $request)
    {
        $query = Domain::query();

        if ($keyword = $request->input('keyword')) {
            $query->where('domain', 'like', "%{$keyword}%");
        }

        if ($request->has('status') && $request->input('status') !== '') {
            $query->where('status', $request->input('status'));
        }

        $domains = $query->orderBy('id', 'desc')->paginate($request->input('limit', 15));

        return ApiResponse::paginate($domains);
    }

    public function store(Request $request)
    {
        $request->validate([
            'domain' => 'required|string|max:255|unique:app_cmspro_domainmanager_domains,domain',
            'description' => 'nullable|string|max:500',
            'remark' => 'nullable|string|max:2000',
            'dns_provider' => 'required|in:dnspod,desec',
            'max_subdomains' => 'nullable|integer|min:0',
            'default_price' => 'nullable|numeric|min:0',
        ]);

        $domain = Domain::create([
            'domain' => $request->domain,
            'description' => $request->description,
            'remark' => $request->remark,
            'dns_provider' => $request->dns_provider,
            'max_subdomains' => $request->max_subdomains ?? 0,
            'default_price' => $request->default_price ?? 0,
            'status' => 1,
        ]);

        // 同步到 DNS 服务商
        $nsServers = null;
        try {
            $provider = DnsProviderFactory::createByName($request->dns_provider);

            // 先查询是否已存在，避免重复添加报错
            $domainInfo = $provider->getDomainInfo($request->domain);
            if ($domainInfo) {
                $nsServers = !empty($domainInfo['ns_servers']) ? implode(',', $domainInfo['ns_servers']) : null;
                $domain->update([
                    'dns_provider_domain_id' => $domainInfo['domain_id'],
                    'ns_servers' => $nsServers,
                ]);
            } else {
                try {
                    $result = $provider->addDomain($request->domain);
                    $nsServers = !empty($result['ns_servers']) ? implode(',', $result['ns_servers']) : null;
                    $domain->update([
                        'dns_provider_domain_id' => $result['domain_id'],
                        'ns_servers' => $nsServers,
                    ]);
                } catch (\Throwable $addErr) {
                    // 域名已存在时，再次尝试获取完整信息
                    if (str_contains($addErr->getMessage(), '已在')) {
                        $domainInfo = $provider->getDomainInfo($request->domain);
                        if ($domainInfo) {
                            $nsServers = !empty($domainInfo['ns_servers']) ? implode(',', $domainInfo['ns_servers']) : null;
                            $domain->update([
                                'dns_provider_domain_id' => $domainInfo['domain_id'],
                                'ns_servers' => $nsServers,
                            ]);
                        }
                    } else {
                        throw $addErr;
                    }
                }
            }
        } catch (\Throwable $e) {
            // DNS 服务商同步失败不影响主域名创建
            \Illuminate\Support\Facades\Log::warning('同步域名到DNS服务商失败', [
                'domain' => $request->domain,
                'error' => $e->getMessage(),
            ]);
        }

        // 将 ns_servers 转为数组返回给前端
        $domainData = $domain->toArray();
        $domainData['ns_servers_array'] = $nsServers ? explode(',', $nsServers) : [];

        return ApiResponse::success($domainData, '主域名添加成功');
    }

    public function show($id)
    {
        $domain = Domain::withCount('subdomains')->findOrFail($id);
        return ApiResponse::success($domain);
    }

    public function update(Request $request, $id)
    {
        $domain = Domain::findOrFail($id);

        $request->validate([
            'domain' => 'required|string|max:255|unique:app_cmspro_domainmanager_domains,domain,' . $id,
            'description' => 'nullable|string|max:500',
            'remark' => 'nullable|string|max:2000',
            'status' => 'required|in:0,1',
            'dns_provider' => 'required|in:dnspod,desec',
            'max_subdomains' => 'nullable|integer|min:0',
            'default_price' => 'nullable|numeric|min:0',
        ]);

        $domain->update($request->only([
            'domain', 'description', 'remark', 'status', 'dns_provider', 'max_subdomains', 'default_price',
        ]));

        return ApiResponse::success($domain, '主域名更新成功');
    }

    /**
     * 快捷更新备注（用于列表页快捷编辑弹窗）
     */
    public function updateRemark(Request $request, $id)
    {
        $domain = Domain::findOrFail($id);

        $request->validate([
            'remark' => 'nullable|string|max:2000',
        ]);

        $domain->update(['remark' => $request->remark]);

        return ApiResponse::success($domain, '备注更新成功');
    }

    public function destroy($id)
    {
        $domain = Domain::findOrFail($id);

        if ($domain->subdomains()->whereIn('status', [0, 1])->count() > 0) {
            return ApiResponse::error(400, '该主域名下还有活跃的子域名，请先回收后再删除');
        }

        // 从 DNS 服务商删除
        if ($domain->dns_provider_domain_id) {
            try {
                $provider = DnsProviderFactory::createByName($domain->dns_provider);
                $provider->deleteDomain($domain->domain);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('从DNS服务商删除域名失败', [
                    'domain' => $domain->domain,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $domain->delete();

        return ApiResponse::success(null, '主域名删除成功');
    }

    public function verifyDns($id)
    {
        $domain = Domain::findOrFail($id);

        if (!$domain->dns_provider_domain_id) {
            return ApiResponse::error(400, '该域名未同步到DNS服务商，无法验证');
        }

        try {
            $provider = DnsProviderFactory::createByName($domain->dns_provider);
            $result = $provider->getRecords($domain->domain);

            return ApiResponse::success([
                'provider_records_count' => count($result['records']),
                'domain_id' => $domain->dns_provider_domain_id,
            ], 'DNS 验证成功');
        } catch (\Throwable $e) {
            return ApiResponse::error(500, 'DNS 验证失败: ' . $e->getMessage());
        }
    }

    /**
     * 手动同步域名到 DNS 服务商
     */
    public function syncToProvider($id)
    {
        $domain = Domain::findOrFail($id);

        try {
            $provider = DnsProviderFactory::createByName($domain->dns_provider);

            // 先查询域名在服务商侧是否已存在
            $domainInfo = $provider->getDomainInfo($domain->domain);

            if ($domainInfo) {
                // 已存在，直接更新本地记录的 ID 和 NS 服务器
                $domain->update([
                    'dns_provider_domain_id' => $domainInfo['domain_id'],
                    'ns_servers' => !empty($domainInfo['ns_servers']) ? implode(',', $domainInfo['ns_servers']) : null,
                ]);

                return ApiResponse::success([
                    'dns_provider_domain_id' => $domainInfo['domain_id'],
                ], '域名已在DNS服务商中存在，已同步ID');
            }

            // 不存在则添加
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

            // 检查并修复域名状态：如果非正常状态则启用
            try {
                $status = $provider->getDomainStatus($domain->domain);
                if (!in_array(strtoupper($status), ['ENABLE', 'NORMAL', 'OK'])) {
                    $provider->setDomainStatus($domain->domain, 'ENABLE');
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('检查/修复域名状态失败', [
                    'domain' => $domain->domain,
                    'error' => $e->getMessage(),
                ]);
            }

            return ApiResponse::success([
                'dns_provider_domain_id' => $result['domain_id'],
            ], '域名已成功同步到DNS服务商');
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('手动同步域名到DNS服务商失败', [
                'domain' => $domain->domain,
                'error' => $e->getMessage(),
            ]);
            return ApiResponse::error(500, '同步到DNS服务商失败: ' . $e->getMessage());
        }
    }
}
