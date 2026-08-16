<?php

namespace App\Apps\CmsproDomainmanager\Controllers\UserApi;

use App\Apps\CmsproDomainmanager\Models\DnsRecord;
use App\Apps\CmsproDomainmanager\Models\Subdomain;
use App\Apps\CmsproDomainmanager\Services\DomainManagerService;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;

class DnsRecordApiController extends Controller
{
    private DomainManagerService $domainManager;

    public function __construct(DomainManagerService $domainManager)
    {
        $this->domainManager = $domainManager;
    }

    public function index(Request $request, $subdomainId)
    {
        $userId = auth('web')->id();
        $subdomain = Subdomain::where('user_id', $userId)->findOrFail($subdomainId);

        $records = DnsRecord::where('subdomain_id', $subdomain->id)
            ->orderBy('id', 'asc')
            ->get();

        return ApiResponse::success($records);
    }

    public function store(Request $request, $subdomainId)
    {
        $userId = auth('web')->id();
        $subdomain = Subdomain::with('domain')->where('user_id', $userId)->findOrFail($subdomainId);

        if ($subdomain->status !== 1) {
            return ApiResponse::error(400, '子域名未开通，无法管理 DNS 记录');
        }

        $request->validate([
            'record_type' => 'required|string|max:10',
            'name' => 'required|string|max:255',
            'value' => 'required|string|max:1000',
            'ttl' => 'nullable|integer|min:60|max:86400',
            'priority' => 'nullable|integer|min:0|max:65535',
        ]);

        $record = DnsRecord::create([
            'subdomain_id' => $subdomain->id,
            'record_type' => strtoupper($request->record_type),
            'name' => $request->name,
            'value' => $request->value,
            'ttl' => $request->ttl ?? 600,
            'priority' => $request->priority,
        ]);

        // 自动同步到 DNS 服务商
        try {
            // 如果子域名尚未在 DNSPod 中作为独立域名添加，先同步
            if (!$subdomain->dns_provider_domain_id) {
                $this->domainManager->syncSubdomainToProviderWithNs($subdomain);
                $subdomain = $subdomain->fresh(); // 重新加载以获取 dns_provider_domain_id
            }

            $domainName = $subdomain->dns_provider_domain_id ? $subdomain->full_domain : $subdomain->domain->domain;
            if ($domainName) {
                $provider = \App\Apps\CmsproDomainmanager\Services\DnsProviderFactory::createByName($subdomain->domain->dns_provider);
                $result = $provider->addRecord(
                    $domainName,
                    $record->name,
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
            \Illuminate\Support\Facades\Log::error('添加DNS记录到服务商失败', [
                'subdomain_id' => $subdomain->id,
                'record_id' => $record->id,
                'error' => $e->getMessage(),
            ]);
            return ApiResponse::success($record, '本地记录已添加，但同步到DNS服务商失败: ' . $e->getMessage());
        }

        return ApiResponse::success($record, 'DNS 记录添加成功');
    }

    public function update(Request $request, $subdomainId, $id)
    {
        $userId = auth('web')->id();
        $subdomain = Subdomain::with('domain')->where('user_id', $userId)->findOrFail($subdomainId);
        $record = DnsRecord::where('subdomain_id', $subdomain->id)->findOrFail($id);

        $request->validate([
            'record_type' => 'required|string|max:10',
            'name' => 'required|string|max:255',
            'value' => 'required|string|max:1000',
            'ttl' => 'nullable|integer|min:60|max:86400',
            'priority' => 'nullable|integer|min:0|max:65535',
            'status' => 'sometimes|in:0,1',
        ]);

        $record->update($request->only([
            'record_type', 'name', 'value', 'ttl', 'priority', 'status',
        ]));

        // 自动同步到 DNS 服务商
        try {
            // 如果子域名尚未在 DNSPod 中作为独立域名添加，先同步
            if (!$subdomain->dns_provider_domain_id) {
                $this->domainManager->syncSubdomainToProviderWithNs($subdomain);
                $subdomain = $subdomain->fresh();
            }

            $domainName = $subdomain->dns_provider_domain_id ? $subdomain->full_domain : $subdomain->domain->domain;
            if ($domainName) {
                $provider = \App\Apps\CmsproDomainmanager\Services\DnsProviderFactory::createByName($subdomain->domain->dns_provider);
                if ($record->dns_provider_record_id) {
                    $provider->updateRecord(
                        $domainName,
                        $record->dns_provider_record_id,
                        $record->name,
                        $record->record_type,
                        $record->value,
                        $record->ttl,
                        $record->priority
                    );
                } else {
                    $result = $provider->addRecord(
                        $domainName,
                        $record->name,
                        $record->record_type,
                        $record->value,
                        $record->ttl,
                        $record->priority
                    );
                    if (!empty($result['record_id'])) {
                        $record->update(['dns_provider_record_id' => $result['record_id']]);
                    }
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('更新DNS记录到服务商失败', [
                'subdomain_id' => $subdomain->id,
                'record_id' => $record->id,
                'error' => $e->getMessage(),
            ]);
            return ApiResponse::success($record, '本地记录已更新，但同步到DNS服务商失败: ' . $e->getMessage());
        }

        return ApiResponse::success($record, 'DNS 记录更新成功');
    }

    public function destroy($subdomainId, $id)
    {
        $userId = auth('web')->id();
        $subdomain = Subdomain::with('domain')->where('user_id', $userId)->findOrFail($subdomainId);
        $record = DnsRecord::where('subdomain_id', $subdomain->id)->findOrFail($id);

        // 先从 DNS 服务商删除
        try {
            // 如果子域名尚未在 DNSPod 中作为独立域名添加，先同步
            if (!$subdomain->dns_provider_domain_id) {
                $this->domainManager->syncSubdomainToProviderWithNs($subdomain);
                $subdomain = $subdomain->fresh();
            }

            $domainName = $subdomain->dns_provider_domain_id ? $subdomain->full_domain : $subdomain->domain->domain;
            if ($domainName && $record->dns_provider_record_id) {
                $provider = \App\Apps\CmsproDomainmanager\Services\DnsProviderFactory::createByName($subdomain->domain->dns_provider);
                $provider->deleteRecord($domainName, $record->dns_provider_record_id);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('从服务商删除DNS记录失败', [
                'subdomain_id' => $subdomain->id,
                'record_id' => $record->id,
                'error' => $e->getMessage(),
            ]);
        }

        $record->delete();

        return ApiResponse::success(null, 'DNS 记录删除成功');
    }

    public function syncToProvider($subdomainId)
    {
        $userId = auth('web')->id();
        $subdomain = Subdomain::with('domain')->where('user_id', $userId)->findOrFail($subdomainId);

        if ($subdomain->status !== 1) {
            return ApiResponse::error(400, '子域名未开通，无法同步');
        }

        try {
            $this->domainManager->syncDnsRecordsToProvider($subdomain);
            return ApiResponse::success(null, 'DNS 记录同步成功');
        } catch (\Throwable $e) {
            return ApiResponse::error(500, '同步失败: ' . $e->getMessage());
        }
    }

    public function changeNameServer(Request $request, $subdomainId)
    {
        $userId = auth('web')->id();
        $subdomain = Subdomain::with('domain')->where('user_id', $userId)->findOrFail($subdomainId);

        $request->validate([
            'name_servers' => 'required|array|min=1',
            'name_servers.*' => 'required|string',
        ]);

        try {
            $this->domainManager->changeNameServer($subdomain, $request->name_servers);
            return ApiResponse::success(null, 'DNS 服务器修改成功');
        } catch (\Throwable $e) {
            return ApiResponse::error(500, '修改失败: ' . $e->getMessage());
        }
    }
}
