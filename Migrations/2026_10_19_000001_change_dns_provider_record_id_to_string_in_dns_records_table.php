<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 迁移：将 dns_provider_record_id 字段由 BIGINT UNSIGNED 改为 VARCHAR(255)
 *
 * 用途：支持 deSEC 等以字符串标识记录的服务商。
 *       DNSPod 使用数字 RecordId，deSEC 的记录以 "{subname}/{type}" 字符串标识。
 *
 * 字段类型：VARCHAR(255) NULL DEFAULT NULL
 * 变更类型：字段类型修改（结构变更，不涉及数据迁移）
 * 风险等级：低（仅放宽字段类型，兼容原有数字 ID 数据）
 * 回滚方案：down() 中先将非纯数字的记录 ID 置 NULL，再改回 BIGINT UNSIGNED
 */
return new class extends Migration
{
    /**
     * 执行迁移
     */
    public function up(): void
    {
        if (!Schema::hasTable('app_cmspro_domainmanager_dns_records')) {
            return;
        }

        if (!Schema::hasColumn('app_cmspro_domainmanager_dns_records', 'dns_provider_record_id')) {
            return;
        }

        // 使用原生 SQL 修改字段类型，避免依赖 doctrine/dbal
        DB::statement("ALTER TABLE `app_cmspro_domainmanager_dns_records` MODIFY `dns_provider_record_id` VARCHAR(255) NULL DEFAULT NULL COMMENT 'DNS服务商侧的记录ID'");
    }

    /**
     * 回滚迁移
     */
    public function down(): void
    {
        if (!Schema::hasTable('app_cmspro_domainmanager_dns_records')) {
            return;
        }

        if (!Schema::hasColumn('app_cmspro_domainmanager_dns_records', 'dns_provider_record_id')) {
            return;
        }

        // 非纯数字的记录 ID（如 deSEC 的 "{subname}/{type}"）无法转回 BIGINT，先置 NULL 避免转换失败
        DB::table('app_cmspro_domainmanager_dns_records')
            ->whereRaw("dns_provider_record_id NOT REGEXP '^[0-9]+$'")
            ->update(['dns_provider_record_id' => null]);

        DB::statement("ALTER TABLE `app_cmspro_domainmanager_dns_records` MODIFY `dns_provider_record_id` BIGINT UNSIGNED NULL COMMENT 'DNS服务商侧的记录ID'");
    }
};