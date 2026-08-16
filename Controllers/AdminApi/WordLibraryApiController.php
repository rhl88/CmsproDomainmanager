<?php

namespace App\Apps\CmsproDomainmanager\Controllers\AdminApi;

use App\Apps\CmsproDomainmanager\Models\WordLibrary;
use App\Apps\CmsproDomainmanager\Services\DomainWordLibraryService;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;

class WordLibraryApiController extends Controller
{
    /**
     * 词库列表（分页，按分类分组）
     */
    public function index(Request $request)
    {
        $query = WordLibrary::query();

        if ($request->input('category')) {
            $query->where('category', $request->input('category'));
        }

        if ($request->has('keyword') && $request->input('keyword') !== '') {
            $query->where('word', 'like', '%' . $request->input('keyword') . '%');
        }

        $items = $query->orderBy('id', 'desc')->paginate($request->input('limit', 15));

        return ApiResponse::paginate($items);
    }

    /**
     * 添加词
     */
    public function store(Request $request)
    {
        $request->validate([
            'category' => 'required|string|max:100',
            'word' => 'required|string|max:100',
        ]);

        $exists = WordLibrary::where('category', $request->category)
            ->where('word', $request->word)
            ->exists();

        if ($exists) {
            return ApiResponse::error(400, '该词已在词库中');
        }

        $item = WordLibrary::create([
            'category' => $request->category,
            'word' => $request->word,
        ]);

        return ApiResponse::success($item, '添加成功');
    }

    /**
     * 更新词
     */
    public function update(Request $request, $id)
    {
        $item = WordLibrary::findOrFail($id);

        $request->validate([
            'category' => 'required|string|max:100',
            'word' => 'required|string|max:100',
            'status' => 'required|in:0,1',
        ]);

        $exists = WordLibrary::where('category', $request->category)
            ->where('word', $request->word)
            ->where('id', '!=', $id)
            ->exists();

        if ($exists) {
            return ApiResponse::error(400, '该词已在词库中');
        }

        $item->update($request->only(['category', 'word', 'status']));

        return ApiResponse::success($item, '更新成功');
    }

    /**
     * 删除词
     */
    public function destroy($id)
    {
        $item = WordLibrary::findOrFail($id);
        $item->delete();

        return ApiResponse::success(null, '删除成功');
    }

    /**
     * 获取所有自定义分类列表
     */
    public function categories()
    {
        $categories = WordLibrary::selectRaw('category, COUNT(*) as count')
            ->groupBy('category')
            ->orderBy('category')
            ->get()
            ->pluck('count', 'category')
            ->toArray();

        return ApiResponse::success($categories);
    }

    /**
     * 预置内置词库到数据库（供用户自定义编辑）
     * POST /api/admin/cmspro/domainmanager/word-library/preset
     */
    public function preset()
    {
        $builtin = DomainWordLibraryService::getBuiltinWords();
        $inserted = 0;
        $skipped = 0;
        $categoryMap = [
            '单拼' => '单拼',
            '双拼' => '双拼',
            '英文数字' => '英文数字',
            '寓意组合' => '寓意组合',
            '高频词汇' => '高频词汇',
            '行业词' => '行业词',
        ];

        foreach ($builtin as $categoryName => $words) {
            $dbCategory = $categoryMap[$categoryName] ?? $categoryName;
            foreach ($words as $word) {
                $exists = WordLibrary::where('category', $dbCategory)
                    ->where('word', $word)
                    ->exists();
                if ($exists) {
                    $skipped++;
                    continue;
                }
                WordLibrary::create([
                    'category' => $dbCategory,
                    'word' => $word,
                ]);
                $inserted++;
            }
        }

        return ApiResponse::success([
            'inserted' => $inserted,
            'skipped' => $skipped,
        ], "预置完成：新增 {$inserted} 条，跳过 {$skipped} 条");
    }
}
