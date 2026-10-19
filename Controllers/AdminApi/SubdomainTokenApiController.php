<?php

namespace App\Apps\CmsproDomainmanager\Controllers\AdminApi;

use App\Apps\CmsproDomainmanager\Models\Subdomain;
use App\Apps\CmsproDomainmanager\Services\SubdomainTokenService;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;

/**
 * 后台子域名受限 API 令牌接口
 *
 * 仅 deSEC 子域名可用；供管理员查看状态、重新签发与吊销。
 */
class SubdomainTokenApiController extends Controller
{
    private SubdomainTokenService $tokenService;

    public function __construct(SubdomainTokenService $tokenService)
    {
        $this->tokenService = $tokenService;
    }

    /**
     * 查询指定子域名的令牌信息
     */
    public function show($id)
    {
        $subdomain = Subdomain::with('domain')->findOrFail($id);

        if (! $this->tokenService->supports($subdomain)) {
            return ApiResponse::error(400, '当前子域名不支持自助 API 令牌');
        }

        return ApiResponse::success($this->tokenService->get($subdomain));
    }

    /**
     * 重置令牌（先吊销旧令牌再签发新令牌）
     */
    public function reset($id)
    {
        $subdomain = Subdomain::with('domain')->findOrFail($id);

        if (! $this->tokenService->supports($subdomain)) {
            return ApiResponse::error(400, '当前子域名不支持自助 API 令牌');
        }

        if ((int) $subdomain->status !== 1) {
            return ApiResponse::error(400, '仅已开通的子域名可签发 API 令牌');
        }

        try {
            $result = $this->tokenService->issue($subdomain);

            return ApiResponse::success([
                'secret' => $result['token'],
                'token_name' => $result['name'],
            ], '令牌已重置');
        } catch (\Throwable $e) {
            return ApiResponse::error(500, '令牌重置失败：' . $e->getMessage());
        }
    }

    /**
     * 吊销令牌
     */
    public function destroy($id)
    {
        $subdomain = Subdomain::with('domain')->findOrFail($id);

        try {
            if (! $this->tokenService->revoke($subdomain)) {
                return ApiResponse::error(500, '令牌吊销失败，请稍后重试');
            }

            return ApiResponse::success(null, '令牌已吊销');
        } catch (\Throwable $e) {
            return ApiResponse::error(500, '令牌吊销失败：' . $e->getMessage());
        }
    }
}