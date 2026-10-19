<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 迁移：清理本应用配置项在 config_items 表中的跨组重复记录
 *
 * 背景：
 *   早期版本使用单一配置组 code（app_cmspro_domainmanager），且框架在
 *   「应用管理」与「应用安装/升级」两条链路上对配置项的匹配条件不一致
 *   （一处按 code + group_id 匹配、找不到则新增；一处仅按 code 全表匹配后
 *   改写 group_id），导致同一配置项 code 在多个分组下各存有一条记录。
 *   升级时框架会把命中记录的 group_id 改写为 manifest 中的分组，与既有
 *   记录触发 config_items 唯一键 (group_id, code) 冲突，导致升级报错。
 *
 * 处理：
 *   仅针对本应用配置项 code（前缀 app_cmspro_domainmanager_）按 code 分组，
 *   每个 code 仅保留一条记录，其余重复副本删除；保留记录的 group_id 随后
 *   由框架的配置同步逻辑归入 manifest 定义的正确分组。
 *   保留优先级：有配置值 > 属于 manifest 生成的配置分组 > id 最小。
 *
 * 变更类型：数据修复（DML）
 * 风险等级：低（仅删除重复副本，保留记录优先携带原有配置值）
 * 回滚方案：数据去重不可逆；被删除的重复副本均由 manifest.json 的
 *           config_groups 定义，框架下次同步配置时可按需重建，无需回滚
 */
return new class extends Migration
{
    /**
     * 本应用标识（与 manifest.json 的 id 一致）
     */
    private const APP_ID = 'cmspro.domainmanager';

    /**
     * 本应用配置项 code 前缀（manifest.json 的 id 中的点号转为下划线）
     */
    private const ITEM_CODE_PREFIX = 'app_cmspro_domainmanager_';

    /**
     * 本应用配置组 code 前缀（manifest 生成的分组 code 为该前缀 + 下划线 + 分组名）
     */
    private const GROUP_CODE_PREFIX = 'app_cmspro_domainmanager';

    /**
     * 执行迁移
     */
    public function up(): void
    {
        if (!Schema::hasTable('config_items') || !Schema::hasTable('config_groups')) {
            return;
        }

        // manifest 生成的配置分组（带下划线后缀），用于识别「当前有效」的配置分组
        $manifestGroupIds = array_map('intval', DB::table('config_groups')
            ->where('app_id', self::APP_ID)
            ->where('code', 'like', self::GROUP_CODE_PREFIX.'\_%')
            ->pluck('id')
            ->all());

        // 找出存在跨组重复的本应用配置项 code
        $duplicatedCodes = DB::table('config_items')
            ->select('code')
            ->where('code', 'like', self::ITEM_CODE_PREFIX.'%')
            ->groupBy('code')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('code');

        foreach ($duplicatedCodes as $code) {
            $items = DB::table('config_items')
                ->where('code', $code)
                ->orderBy('id')
                ->get(['id', 'group_id', 'value']);

            if ($items->count() <= 1) {
                continue;
            }

            // 优先保留携带配置值的记录，避免去重造成配置丢失
            $candidates = $items->filter(
                fn ($item) => $item->value !== null && $item->value !== ''
            );
            if ($candidates->isEmpty()) {
                $candidates = $items;
            }

            // 其次优先保留位于 manifest 生成分组内的记录（通常是用户最近一次保存的配置）
            $inManifestGroup = $candidates->filter(
                fn ($item) => in_array((int) $item->group_id, $manifestGroupIds, true)
            );
            if ($inManifestGroup->isNotEmpty()) {
                $candidates = $inManifestGroup;
            }

            // 最后取最早创建的记录，并删除其余重复副本
            $keeper = $candidates->sortBy('id')->first();

            DB::table('config_items')
                ->where('code', $code)
                ->where('id', '!=', $keeper->id)
                ->delete();
        }
    }

    /**
     * 回滚迁移
     */
    public function down(): void
    {
        // 数据去重不可逆：被删除的重复副本均由 manifest.json 的 config_groups 定义，
        // 框架下一次同步配置时可按需重建，此处无需（也无法）回滚
    }
};