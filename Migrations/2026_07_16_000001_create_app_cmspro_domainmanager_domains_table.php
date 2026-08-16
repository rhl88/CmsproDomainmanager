<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_cmspro_domainmanager_domains')) {
            return;
        }

        Schema::create('app_cmspro_domainmanager_domains', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->string('domain', 255)->comment('主域名，如 bang.fan');
            $table->string('description', 500)->nullable()->comment('域名描述/备注');
            $table->unsignedTinyInteger('status')->default(1)->comment('状态：0-禁用 1-启用');
            $table->string('dns_provider', 50)->default('dnspod')->comment('DNS服务商：dnspod-腾讯云DNS');
            $table->string('dns_provider_domain_id', 100)->nullable()->comment('DNS服务商侧的域名ID');
            $table->string('ns_servers', 1000)->nullable()->comment('默认DNS服务器，逗号分隔');
            $table->unsignedBigInteger('apply_count')->default(0)->comment('已申请子域名数量');
            $table->unsignedBigInteger('max_subdomains')->default(0)->comment('最大子域名数，0为不限制');
            $table->decimal('default_price', 10, 2)->default(0.00)->comment('默认注册费用，0为免费');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');

            $table->unique('domain');
            $table->index('status');
        });

        DB::statement("ALTER TABLE `app_cmspro_domainmanager_domains` COMMENT '主域名表'");
    }

    public function down(): void
    {
        Schema::dropIfExists('app_cmspro_domainmanager_domains');
    }
};
