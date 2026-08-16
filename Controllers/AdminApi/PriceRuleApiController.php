<?php

namespace App\Apps\CmsproDomainmanager\Controllers\AdminApi;

use App\Apps\CmsproDomainmanager\Models\Domain;
use App\Apps\CmsproDomainmanager\Models\PriceRule;
use App\Apps\CmsproDomainmanager\Services\DomainWordLibraryService;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;

class PriceRuleApiController extends Controller
{
    public function index(Request $request)
    {
        $query = PriceRule::with(['domain' => function ($q) {
            $q->select('id', 'domain');
        }]);

        if ($request->input('domain_id')) {
            $query->where('domain_id', $request->input('domain_id'));
        }

        if ($request->input('price_type')) {
            $query->where('price_type', $request->input('price_type'));
        }

        $items = $query->orderBy('id', 'desc')->paginate($request->input('limit', 15));

        return ApiResponse::paginate($items);
    }

    public function store(Request $request)
    {
        $request->validate([
            'domain_id' => 'required|exists:app_cmspro_domainmanager_domains,id',
            'prefix_pattern' => 'required|string|max:255',
            'name' => 'nullable|string|max:255',
            'price' => 'required|numeric|min:0',
            'price_type' => 'required|in:premium,reserved',
        ]);

        $item = PriceRule::create($request->only([
            'domain_id', 'prefix_pattern', 'name', 'price', 'price_type',
        ]));

        return ApiResponse::success($item, '定价规则添加成功');
    }

    public function show($id)
    {
        $item = PriceRule::with('domain')->findOrFail($id);
        return ApiResponse::success($item);
    }

    public function update(Request $request, $id)
    {
        $item = PriceRule::findOrFail($id);

        $request->validate([
            'prefix_pattern' => 'required|string|max:255',
            'name' => 'nullable|string|max:255',
            'price' => 'required|numeric|min:0',
            'price_type' => 'required|in:premium,reserved',
            'status' => 'required|in:0,1',
        ]);

        $item->update($request->only([
            'prefix_pattern', 'name', 'price', 'price_type', 'status',
        ]));

        return ApiResponse::success($item, '定价规则更新成功');
    }

    public function destroy($id)
    {
        $item = PriceRule::findOrFail($id);
        $item->delete();

        return ApiResponse::success(null, '定价规则删除成功');
    }

    /**
     * 批量添加定价规则（从词库选择）
     * POST /api/admin/cmspro/domainmanager/price-rules/batch
     */
    public function batchStore(Request $request)
    {
        $request->validate([
            'domain_id' => 'required|exists:app_cmspro_domainmanager_domains,id',
            'words' => 'required|array|min:1|max:500',
            'words.*' => 'required|string|max:100',
            'price' => 'required|numeric|min:0',
            'price_type' => 'required|in:premium,reserved',
            'name' => 'nullable|string|max:255',
        ]);

        $domainId = $request->domain_id;
        $words = $request->words;
        $price = $request->price;
        $priceType = $request->price_type;
        $ruleName = $request->name ?: ($priceType === 'premium' ? '溢价词' : '保留词');

        // 获取当前主域名下已存在的前缀模式，去重
        $existingPatterns = PriceRule::where('domain_id', $domainId)
            ->pluck('prefix_pattern')
            ->toArray();

        $inserted = 0;
        $skipped = 0;
        $errors = [];

        foreach ($words as $word) {
            $word = trim($word);
            if (empty($word)) {
                continue;
            }

            // 检查是否已存在
            if (in_array($word, $existingPatterns)) {
                $skipped++;
                continue;
            }

            try {
                PriceRule::create([
                    'domain_id' => $domainId,
                    'prefix_pattern' => $word,
                    'name' => $ruleName,
                    'price' => $price,
                    'price_type' => $priceType,
                ]);
                $inserted++;
            } catch (\Throwable $e) {
                $errors[] = $word;
            }
        }

        return ApiResponse::success([
            'inserted' => $inserted,
            'skipped' => $skipped,
            'errors' => $errors,
        ], "批量添加完成：成功 {$inserted} 条，跳过 {$skipped} 条" . (!empty($errors) ? '，失败 ' . count($errors) . ' 条' : ''));
    }

    /**
     * 获取内置词库分类及词列表
     * GET /api/admin/cmspro/domainmanager/price-rules/word-library
     */
    public function wordLibrary(Request $request)
    {
        $category = $request->input('category');

        if ($category) {
            $words = DomainWordLibraryService::getWordsByCategory($category);
            return ApiResponse::success([
                'category' => $category,
                'words' => $words,
                'total' => count($words),
            ]);
        }

        return ApiResponse::success([
            'categories' => DomainWordLibraryService::getCategories(),
        ]);
    }
}
