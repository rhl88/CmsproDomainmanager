<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_cmspro_domainmanager_price_rules')) {
            return;
        }

        Schema::create('app_cmspro_domainmanager_price_rules', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->unsignedBigInteger('domain_id')->comment('所属主域名ID，关联app_cmspro_domainmanager_domains表');
            $table->string('prefix_pattern', 255)->comment('前缀匹配模式，支持*通配符，如 vip-* / gold');
            $table->string('name', 255)->nullable()->comment('定价名称，如"黄金词"');
            $table->decimal('price', 10, 2)->default(0.00)->comment('价格');
            $table->string('price_type', 20)->default('premium')->comment('价格类型：premium-溢价 reserved-保留');
            $table->unsignedTinyInteger('status')->default(1)->comment('状态：0-禁用 1-启用');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');

            $table->index('domain_id');
            $table->index('price_type');
        });

        DB::statement("ALTER TABLE `app_cmspro_domainmanager_price_rules` COMMENT '溢价域名定价规则表'");
    }

    public function down(): void
    {
        Schema::dropIfExists('app_cmspro_domainmanager_price_rules');
    }
};
