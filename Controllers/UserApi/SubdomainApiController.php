<?php

namespace App\Apps\CmsproDomainmanager\Controllers\UserApi;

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
        $userId = auth('web')->id();

        $query = Subdomain::with(['domain' => function ($q) {
            $q->select('id', 'domain');
        }])
        ->where('user_id', $userId);

        if ($request->has('status') && $request->input('status') !== '') {
            $query->where('status', $request->input('status'));
        }

        if ($keyword = $request->input('keyword')) {
            $query->where('full_domain', 'like', "%{$keyword}%");
        }

        $subdomains = $query->orderBy('id', 'desc')->paginate($request->input('limit', 15));

        return ApiResponse::paginate($subdomains);
    }

    public function apply(Request $request)
    {
        $request->validate([
            'domain_id' => 'required|exists:app_cmspro_domainmanager_domains,id',
            'prefix' => 'required|string|max:255|regex:/^[a-zA-Z0-9]([a-zA-Z0-9\-]*[a-zA-Z0-9])?$/',
        ]);

        $userId = auth('web')->id();

        // 检查数量限制
        $countConfig = \App\Models\ConfigItem::where('code', 'app_cmspro_domainmanager_apply_max_domains')->value('value') ?? '50';
        $maxCount = (int) $countConfig;

        $currentCount = Subdomain::where('user_id', $userId)->whereIn('status', [0, 1])->count();
        if ($currentCount >= $maxCount) {
            return ApiResponse::error(400, '您已到达最大子域名数量限制（' . $maxCount . '个）');
        }

        try {
            $subdomain = $this->domainManager->applySubdomain([
                'domain_id' => $request->domain_id,
                'prefix' => $request->prefix,
                'user_id' => $userId,
            ]);

            return ApiResponse::success($subdomain, '子域名申请成功');
        } catch (\Throwable $e) {
            return ApiResponse::error(400, '申请失败: ' . $e->getMessage());
        }
    }

    public function show($id)
    {
        $userId = auth('web')->id();
        $subdomain = Subdomain::with('domain')
            ->where('user_id', $userId)
            ->withCount('dnsRecords')
            ->findOrFail($id);

        return ApiResponse::success($subdomain);
    }

    /**
     * 续期子域名
     */
    public function renew(Request $request, $id)
    {
        $request->validate([
            'years' => 'nullable|integer|min:1|max:10',
        ]);

        $userId = auth('web')->id();
        $years = (int) ($request->input('years', 1));

        try {
            $result = $this->domainManager->renewSubdomain((int) $id, $userId, $years);
            return ApiResponse::success($result['subdomain'], $result['message']);
        } catch (\Throwable $e) {
            return ApiResponse::error(400, $e->getMessage());
        }
    }
}
