<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 为主域名表新增 remark（备注）字段
 *
 * 用途：用于记录域名维护信息（如购买渠道、续费提醒、负责人等），与 description（对外描述）区分。
 * 字段类型：TEXT，可存储较长文本，允许为 NULL。
 *
 * 变更类型：DDL（结构变更）
 * 风险等级：低（仅新增可为空字段，不影响现有数据）
 * 回滚方案：DROP COLUMN remark
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('app_cmspro_domainmanager_domains')) {
            return;
        }

        if (Schema::hasColumn('app_cmspro_domainmanager_domains', 'remark')) {
            return;
        }

        Schema::table('app_cmspro_domainmanager_domains', function (Blueprint $table) {
            // 在 description 字段后追加 remark 字段
            $table->text('remark')->nullable()->after('description')->comment('域名维护备注（对内）：记录购买渠道、续费提醒、负责人等维护信息');
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('app_cmspro_domainmanager_domains')) {
            return;
        }

        if (!Schema::hasColumn('app_cmspro_domainmanager_domains', 'remark')) {
            return;
        }

        Schema::table('app_cmspro_domainmanager_domains', function (Blueprint $table) {
            $table->dropColumn('remark');
        });
    }
};
