<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_cmspro_domainmanager_subdomains')) {
            return;
        }

        Schema::create('app_cmspro_domainmanager_subdomains', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->unsignedBigInteger('domain_id')->comment('所属主域名ID，关联app_cmspro_domainmanager_domains表');
            $table->string('prefix', 255)->comment('子域名前缀，如 blog');
            $table->string('full_domain', 255)->comment('完整子域名，如 blog.bang.fan');
            $table->unsignedBigInteger('user_id')->nullable()->comment('所属用户ID，关联users表');
            $table->decimal('price', 10, 2)->default(0.00)->comment('注册费用');
            $table->unsignedTinyInteger('status')->default(0)->comment('状态：0-待审核 1-已开通 2-已禁用 3-已回收');
            $table->unsignedTinyInteger('is_premium')->default(0)->comment('是否溢价域名：0-否 1-是');
            $table->string('dns_provider_subdomain_id', 100)->nullable()->comment('DNS服务商侧的子域名/记录ID');
            $table->timestamp('expired_at')->nullable()->comment('过期时间');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');

            $table->unique('full_domain');
            $table->index('domain_id');
            $table->index('user_id');
            $table->index('status');
            $table->index(['domain_id', 'prefix']);
        });

        DB::statement("ALTER TABLE `app_cmspro_domainmanager_subdomains` COMMENT '子域名表'");
    }

    public function down(): void
    {
        Schema::dropIfExists('app_cmspro_domainmanager_subdomains');
    }
};
