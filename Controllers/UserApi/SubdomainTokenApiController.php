<?php

namespace App\Apps\CmsproDomainmanager\Controllers\UserApi;

use App\Apps\CmsproDomainmanager\Models\Subdomain;
use App\Apps\CmsproDomainmanager\Services\SubdomainTokenService;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;

/**
 * 用户端子域名受限 API 令牌接口
 *
 * 仅 deSEC 子域名可用；令牌只能读写自身 subname，供 DDNS 客户端使用。
 */
class SubdomainTokenApiController extends Controller
{
    private SubdomainTokenService $tokenService;

    public function __construct(SubdomainTokenService $tokenService)
    {
        $this->tokenService = $tokenService;
    }

    /**
     * 查询当前用户某子域名的令牌信息
     */
    public function show($subdomainId)
    {
        $subdomain = $this->findOwnedSubdomain($subdomainId);
        if (! $subdomain) {
            return ApiResponse::error(404, '子域名不存在');
        }

        if (! $this->tokenService->supports($subdomain)) {
            return ApiResponse::error(400, '当前子域名不支持自助 API 令牌');
        }

        return ApiResponse::success($this->tokenService->get($subdomain));
    }

    /**
     * 生成（或重新生成）当前用户某子域名的令牌
     */
    public function generate($subdomainId)
    {
        $subdomain = $this->findOwnedSubdomain($subdomainId);
        if (! $subdomain) {
            return ApiResponse::error(404, '子域名不存在');
        }

        if (! $this->tokenService->supports($subdomain)) {
            return ApiResponse::error(400, '当前子域名不支持自助 API 令牌');
        }

        if ((int) $subdomain->status !== 1) {
            return ApiResponse::error(400, '仅已开通的子域名可生成 API 令牌');
        }

        try {
            $result = $this->tokenService->issue($subdomain);

            return ApiResponse::success([
                'secret' => $result['token'],
                'token_name' => $result['name'],
            ], '令牌生成成功，请立即妥善保存');
        } catch (\Throwable $e) {
            return ApiResponse::error(500, '令牌生成失败：' . $e->getMessage());
        }
    }

    /**
     * 查询当前用户名下的指定子域名（含主域名）
     */
    private function findOwnedSubdomain($subdomainId): ?Subdomain
    {
        return Subdomain::with('domain')
            ->where('user_id', auth('web')->id())
            ->find($subdomainId);
    }
}