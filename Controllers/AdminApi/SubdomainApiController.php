<?php

namespace App\Apps\CmsproDomainmanager\Controllers\AdminApi;

use App\Apps\CmsproDomainmanager\Models\Domain;
use App\Apps\CmsproDomainmanager\Models\Subdomain;
use App\Apps\CmsproDomainmanager\Services\DomainManagerService;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;

class SubdomainApiController extends Controller
{
    private DomainManagerService $domainManager;

    public function __construct(DomainManagerService $domainManager)
    {
        $this->domainManager = $domainManager;
    }

    public function index(Request $request)
    {
        $query = Subdomain::with(['domain' => function ($q) {
            $q->select('id', 'domain');
        }, 'user' => function ($q) {
            $q->select('id', 'username');
        }]);

        if ($request->input('domain_id')) {
            $query->where('domain_id', $request->input('domain_id'));
        }

        if ($request->has('status') && $request->input('status') !== '') {
            $query->where('status', $request->input('status'));
        }

        if ($keyword = $request->input('keyword')) {
            $query->where(function ($q) use ($keyword) {
                $q->where('full_domain', 'like', "%{$keyword}%")
                  ->orWhere('prefix', 'like', "%{$keyword}%");
            });
        }

        $subdomains = $query->orderBy('id', 'desc')->paginate($request->input('limit', 15));

        return ApiResponse::paginate($subdomains);
    }

    public function show($id)
    {
        $subdomain = Subdomain::with('domain')->withCount('dnsRecords')->findOrFail($id);
        return ApiResponse::success($subdomain);
    }

    public function updateStatus(Request $request, $id)
    {
        $request->validate([
            'status' => 'required|in:0,1,2',
        ]);

        $subdomain = Subdomain::findOrFail($id);
        $oldStatus = $subdomain->status;
        $subdomain->update(['status' => $request->status]);

        // 如果是审核通过（从待审核到已开通）
        if ($oldStatus === 0 && $request->status == 1) {
            $this->domainManager->approveSubdomain($id);
        } elseif ($oldStatus === 1 && $request->status == 2) {
            // 从已开通改为已禁用：吊销子域名令牌
            $this->domainManager->revokeSubdomainToken($subdomain);
        } elseif ($oldStatus === 2 && $request->status == 1) {
            // 从已禁用恢复为已开通：重新签发子域名令牌（DNS 解析恢复沿用续期流程）
            $this->domainManager->issueSubdomainToken($subdomain->fresh());
        }

        return ApiResponse::success($subdomain, '状态更新成功');
    }

    public function recycle($id)
    {
        try {
            $this->domainManager->recycleSubdomain($id);
            return ApiResponse::success(null, '子域名已回收');
        } catch (\Throwable $e) {
            return ApiResponse::error(500, '回收失败: ' . $e->getMessage());
        }
    }

    /**
     * 彻底删除已回收的子域名（释放域名供重新申请）
     * 仅允许删除状态为3（已回收）的子域名
     */
    public function destroy($id)
    {
        $subdomain = Subdomain::with('domain')->findOrFail($id);

        if ($subdomain->status !== 3) {
            return ApiResponse::error(400, '仅允许删除已回收的子域名');
        }

        try {
            $domain = $subdomain->domain;

            if ($domain && $domain->dns_provider) {
                try {
                    $provider = \App\Apps\CmsproDomainmanager\Services\DnsProviderFactory::createByName($domain->dns_provider);

                    // 反向操作步骤1：删除子域名作为独立域名（连同其下所有解析记录一起移除）
                    if ($subdomain->dns_provider_domain_id) {
                        try {
                            $provider->deleteDomain($subdomain->full_domain);
                        } catch (\Throwable $e) {
                            \Illuminate\Support\Facades\Log::warning('删除子域名独立域名失败', [
                                'subdomain' => $subdomain->full_domain,
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }

                    // 反向操作步骤2：删除主域名下该子域名的 NS 记录
                    // 注册时在主域名下添加了 sub 的 NS 记录，删除时需清理
                    $nsRecords = $provider->getRecords($domain->domain);
                    foreach ($nsRecords['records'] ?? [] as $record) {
                        if ($record['record_type'] === 'NS' && $record['name'] === $subdomain->prefix) {
                            try {
                                $provider->deleteRecord($domain->domain, $record['record_id']);
                            } catch (\Throwable $e) {
                                \Illuminate\Support\Facades\Log::warning('删除主域名NS记录失败', [
                                    'domain' => $domain->domain,
                                    'record_id' => $record['record_id'],
                                    'error' => $e->getMessage(),
                                ]);
                            }
                        }
                    }

                    // 反向操作步骤3：清理主域名下该子域名前缀的其他记录（兜底）
                    $mainDomainRecords = $provider->getRecords($domain->domain, $subdomain->prefix);
                    foreach ($mainDomainRecords['records'] ?? [] as $record) {
                        try {
                            $provider->deleteRecord($domain->domain, $record['record_id']);
                        } catch (\Throwable $e) {
                            \Illuminate\Support\Facades\Log::warning('删除主域名下的子域名记录失败', [
                                'subdomain_id' => $subdomain->id,
                                'record_id' => $record['record_id'],
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('同步删除DNS服务商数据失败', [
                        'subdomain_id' => $subdomain->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            // 吊销子域名令牌（幂等兜底；已由回收流程吊销的此处无副作用）
            $this->domainManager->revokeSubdomainToken($subdomain);

            // 删除关联的本地 DNS 记录
            \App\Apps\CmsproDomainmanager\Models\DnsRecord::where('subdomain_id', $subdomain->id)->delete();

            // 删除子域名记录
            $subdomain->delete();

            return ApiResponse::success(null, '子域名已删除并释放');
        } catch (\Throwable $e) {
            return ApiResponse::error(500, '删除失败: ' . $e->getMessage());
        }
    }

    /**
     * 切换 DNS 服务商侧状态（启用/暂停）
     */
    public function toggleDnsStatus($id)
    {
        $subdomain = Subdomain::findOrFail($id);

        if (!$subdomain->dns_provider_domain_id) {
            return ApiResponse::error(400, '该子域名未在DNS服务商中添加');
        }

        try {
            $provider = \App\Apps\CmsproDomainmanager\Services\DnsProviderFactory::createByName($subdomain->domain->dns_provider);

            // 获取当前 DNS 状态
            $currentStatus = $provider->getDomainStatus($subdomain->full_domain);
            $newStatus = strtoupper($currentStatus) === 'ENABLE' ? 'DISABLE' : 'ENABLE';

            $provider->setDomainStatus($subdomain->full_domain, $newStatus);

            // deSEC 等不支持域名状态 API 的服务商在暂停时会清空记录，启用后需重新同步记录恢复解析
            // 对 DNSPod 等支持状态 API 的服务商为幂等操作，无副作用
            if ($newStatus === 'ENABLE') {
                $this->domainManager->syncDnsRecordsToProvider($subdomain->fresh());
            }

            // 更新本地记录
            $subdomain->update(['dns_provider_status' => $newStatus]);

            return ApiResponse::success([
                'dns_provider_status' => $newStatus,
            ], 'DNS状态已切换为：' . $newStatus);
        } catch (\Throwable $e) {
            return ApiResponse::error(500, 'DNS状态切换失败: ' . $e->getMessage());
        }
    }

    /**
     * 同步单个子域名到 DNS 服务商
     */
    public function syncSubdomain($id)
    {
        $subdomain = Subdomain::findOrFail($id);

        if (!in_array($subdomain->status, [0, 1])) {
            return ApiResponse::error(400, '仅待审核或已开通状态的子域名可同步');
        }

        try {
            $this->domainManager->syncSubdomainToProviderWithNs($subdomain);

            // 如果子域名是待审核状态，同步后自动开通
            if ($subdomain->status === 0) {
                $subdomain->update(['status' => 1]);
            }

            return ApiResponse::success($subdomain->fresh(), '子域名已同步到DNS服务商');
        } catch (\Throwable $e) {
            return ApiResponse::error(500, '同步失败: ' . $e->getMessage());
        }
    }

    /**
     * 批量同步所有未同步的已开通子域名
     */
    public function syncUnsynced()
    {
        // 查找已开通但未同步到DNS服务商的子域名
        $unsynced = Subdomain::where('status', 1)
            ->whereNull('dns_provider_domain_id')
            ->get();

        if ($unsynced->isEmpty()) {
            return ApiResponse::success(null, '没有需要同步的子域名');
        }

        $success = 0;
        $failed = 0;
        $errors = [];

        foreach ($unsynced as $subdomain) {
            try {
                $this->domainManager->syncSubdomainToProviderWithNs($subdomain);
                $success++;
            } catch (\Throwable $e) {
                $failed++;
                $errors[] = $subdomain->full_domain . ': ' . $e->getMessage();
            }
        }

        $message = "同步完成：成功 {$success} 个" . ($failed > 0 ? "，失败 {$failed} 个" : '');
        return ApiResponse::success([
            'success' => $success,
            'failed' => $failed,
            'errors' => $errors,
        ], $message);
    }

    /**
     * 同步 DNS 状态（从服务商拉取最新状态）
     */
    public function syncDnsStatus($id)
    {
        $subdomain = Subdomain::findOrFail($id);

        if (!$subdomain->dns_provider_domain_id) {
            return ApiResponse::error(400, '该子域名未在DNS服务商中添加');
        }

        try {
            $provider = \App\Apps\CmsproDomainmanager\Services\DnsProviderFactory::createByName($subdomain->domain->dns_provider);
            $status = $provider->getDomainStatus($subdomain->full_domain);
            $subdomain->update(['dns_provider_status' => $status]);

            return ApiResponse::success([
                'dns_provider_status' => $status,
            ], 'DNS状态已同步');
        } catch (\Throwable $e) {
            return ApiResponse::error(500, '同步失败: ' . $e->getMessage());
        }
    }
}
