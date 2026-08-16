<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_cmspro_domainmanager_dns_records')) {
            return;
        }

        Schema::create('app_cmspro_domainmanager_dns_records', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->unsignedBigInteger('subdomain_id')->comment('所属子域名ID，关联app_cmspro_domainmanager_subdomains表');
            $table->string('record_type', 10)->comment('记录类型：A/AAAA/CNAME/MX/TXT/NS/SRV/CA等');
            $table->string('name', 255)->default('@')->comment('主机记录，如 www / @ / *');
            $table->string('value', 1000)->comment('记录值');
            $table->unsignedInteger('ttl')->default(600)->comment('TTL值，单位秒');
            $table->unsignedSmallInteger('priority')->nullable()->default(0)->comment('优先级，MX/SRV类型使用');
            $table->unsignedBigInteger('dns_provider_record_id')->nullable()->comment('DNS服务商侧的记录ID');
            $table->unsignedTinyInteger('status')->default(1)->comment('状态：0-禁用 1-启用');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');

            $table->index('subdomain_id', 'dm_dns_subdomain_idx');
            $table->index(['subdomain_id', 'record_type'], 'dm_dns_subdomain_type_idx');
        });

        DB::statement("ALTER TABLE `app_cmspro_domainmanager_dns_records` COMMENT 'DNS解析记录表'");
    }

    public function down(): void
    {
        Schema::dropIfExists('app_cmspro_domainmanager_dns_records');
    }
};
