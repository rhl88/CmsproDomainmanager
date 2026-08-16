<?php

namespace App\Apps\CmsproDomainmanager\Controllers\HomeApi;

use App\Apps\CmsproDomainmanager\Services\DomainManagerService;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ApplyApiController extends Controller
{
    private DomainManagerService $domainManager;

    public function __construct(DomainManagerService $domainManager)
    {
        $this->domainManager = $domainManager;
    }

    /**
     * 申请子域名
     * POST /api/domain/apply
     */
    public function apply(Request $request)
    {
        $request->validate([
            'domain' => 'required|string|max:255',
            'years' => 'required|integer|min:1|max:10',
        ]);

        $user = Auth::guard('web')->user();
        if (!$user) {
            return ApiResponse::error(401, '请先登录');
        }

        $domain = $request->input('domain');
        $years = (int) $request->input('years');

        try {
            $result = $this->domainManager->applySubdomainWithPayment(
                $domain,
                $user->id,
                $years
            );

            return ApiResponse::success($result['subdomain'], $result['message']);
        } catch (\RuntimeException $e) {
            return ApiResponse::error(400, $e->getMessage());
        } catch (\Throwable $e) {
            return ApiResponse::error(500, '申请失败：' . $e->getMessage());
        }
    }

    /**
     * 计算域名费用
     * POST /api/domain/calculate-price
     */
    public function calculatePrice(Request $request)
    {
        $request->validate([
            'domain' => 'required|string|max:255',
            'years' => 'required|integer|min:1|max:10',
        ]);

        $domain = $request->input('domain');
        $years = (int) $request->input('years');

        // 解析域名
        $parts = explode('.', $domain);
        if (count($parts) < 3) {
            return ApiResponse::error(400, '域名格式不正确');
        }

        $prefix = $parts[0];
        $mainDomain = implode('.', array_slice($parts, 1));

        $priceInfo = $this->domainManager->calculatePriceByDomain($mainDomain, $prefix);

        $totalPrice = $priceInfo['price'] * $years;

        return ApiResponse::success([
            'price_per_year' => $priceInfo['price'],
            'years' => $years,
            'total_price' => $totalPrice,
            'is_premium' => $priceInfo['is_premium'],
            'free' => $priceInfo['price'] <= 0,
        ]);
    }
}
