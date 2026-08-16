<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_cmspro_domainmanager_blacklist')) {
            return;
        }

        Schema::create('app_cmspro_domainmanager_blacklist', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->unsignedBigInteger('domain_id')->comment('所属主域名ID，关联app_cmspro_domainmanager_domains表');
            $table->string('prefix', 255)->comment('禁止申请的子域名前缀');
            $table->string('reason', 500)->nullable()->comment('禁止原因');
            $table->unsignedTinyInteger('status')->default(1)->comment('状态：0-禁用 1-启用');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');

            $table->unique(['domain_id', 'prefix']);
            $table->index('domain_id');
        });

        DB::statement("ALTER TABLE `app_cmspro_domainmanager_blacklist` COMMENT '子域名黑名单表'");
    }

    public function down(): void
    {
        Schema::dropIfExists('app_cmspro_domainmanager_blacklist');
    }
};
