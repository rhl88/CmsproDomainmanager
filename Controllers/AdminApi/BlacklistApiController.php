<?php

namespace App\Apps\CmsproDomainmanager\Controllers\AdminApi;

use App\Apps\CmsproDomainmanager\Models\Blacklist;
use App\Apps\CmsproDomainmanager\Models\Domain;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class BlacklistApiController extends Controller
{
    public function index(Request $request)
    {
        $query = Blacklist::with(['domain' => function ($q) {
            $q->select('id', 'domain');
        }]);

        if ($request->input('domain_id')) {
            $query->where('domain_id', $request->input('domain_id'));
        }

        if ($keyword = $request->input('keyword')) {
            $query->where('prefix', 'like', "%{$keyword}%");
        }

        $items = $query->orderBy('id', 'desc')->paginate($request->input('limit', 15));

        return ApiResponse::paginate($items);
    }

    public function store(Request $request)
    {
        $request->validate([
            'domain_id' => 'required|exists:app_cmspro_domainmanager_domains,id',
            'prefix' => 'required|string|max:255',
            'reason' => 'nullable|string|max:500',
        ]);

        $exists = Blacklist::where('domain_id', $request->domain_id)
            ->where('prefix', $request->prefix)
            ->exists();

        if ($exists) {
            return ApiResponse::error(400, '该前缀已在黑名单中');
        }

        $item = Blacklist::create($request->only(['domain_id', 'prefix', 'reason']));

        return ApiResponse::success($item, '黑名单添加成功');
    }

    public function show($id)
    {
        $item = Blacklist::with('domain')->findOrFail($id);
        return ApiResponse::success($item);
    }

    public function update(Request $request, $id)
    {
        $item = Blacklist::findOrFail($id);

        $request->validate([
            'prefix' => 'required|string|max:255',
            'reason' => 'nullable|string|max:500',
            'status' => 'required|in:0,1',
        ]);

        $exists = Blacklist::where('domain_id', $item->domain_id)
            ->where('prefix', $request->prefix)
            ->where('id', '!=', $id)
            ->exists();

        if ($exists) {
            return ApiResponse::error(400, '该前缀已在黑名单中');
        }

        $item->update($request->only(['prefix', 'reason', 'status']));

        return ApiResponse::success($item, '黑名单更新成功');
    }

    public function destroy($id)
    {
        $item = Blacklist::findOrFail($id);
        $item->delete();

        return ApiResponse::success(null, '黑名单删除成功');
    }

    /**
     * 批量添加黑名单
     */
    public function batchStore(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'domain_id' => 'required|exists:app_cmspro_domainmanager_domains,id',
            'prefixes' => 'required|string',
            'reason' => 'nullable|string|max:500',
        ]);

        if ($validator->fails()) {
            return ApiResponse::error(400, $validator->errors()->first());
        }

        // 按行拆分前缀，过滤空行，去重
        $lines = explode("\n", $request->prefixes);
        $prefixes = [];
        foreach ($lines as $line) {
            $prefix = trim($line);
            if ($prefix !== '') {
                $prefixes[] = $prefix;
            }
        }
        $prefixes = array_unique($prefixes);

        if (empty($prefixes)) {
            return ApiResponse::error(400, '请至少输入一个前缀');
        }

        $domainId = $request->domain_id;
        $reason = $request->reason;

        // 查询已存在的黑名单
        $existing = Blacklist::where('domain_id', $domainId)
            ->whereIn('prefix', $prefixes)
            ->pluck('prefix')
            ->toArray();
        $existing = array_map('trim', $existing);

        $inserted = 0;
        $skipped = 0;
        $failed = [];

        foreach ($prefixes as $prefix) {
            if (in_array($prefix, $existing)) {
                $skipped++;
                continue;
            }
            try {
                Blacklist::create([
                    'domain_id' => $domainId,
                    'prefix' => $prefix,
                    'reason' => $reason,
                ]);
                $inserted++;
            } catch (\Throwable $e) {
                $skipped++;
                $failed[] = $prefix;
            }
        }

        $message = "批量添加完成：成功 {$inserted} 条";
        if ($skipped > 0) {
            $message .= "，跳过 {$skipped} 条";
        }

        return ApiResponse::success([
            'inserted' => $inserted,
            'skipped' => $skipped,
            'failed' => $failed,
        ], $message);
    }
}
