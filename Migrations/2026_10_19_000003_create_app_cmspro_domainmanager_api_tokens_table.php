<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 执行迁移：创建子域名受限 API 令牌表
     */
    public function up(): void
    {
        if (Schema::hasTable('app_cmspro_domainmanager_api_tokens')) {
            return;
        }

        Schema::create('app_cmspro_domainmanager_api_tokens', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->unsignedBigInteger('subdomain_id')->comment('所属子域名ID');
            $table->unsignedBigInteger('user_id')->nullable()->comment('令牌归属用户ID');
            $table->string('provider', 32)->default('desec')->comment('DNS服务商标识');
            $table->string('domain', 255)->comment('主域名（deSEC zone）');
            $table->string('subname', 255)->default('')->comment('子域名前缀（deSEC subname）');
            $table->string('token_id', 64)->nullable()->comment('服务商侧令牌ID');
            $table->string('token_name', 178)->nullable()->comment('服务商侧令牌名称');
            $table->text('token_secret')->nullable()->comment('加密后的令牌密钥');
            $table->unsignedTinyInteger('status')->default(1)->comment('状态：0=已吊销 1=有效');
            $table->timestamp('last_issued_at')->nullable()->comment('最近签发时间');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');

            $table->unique('subdomain_id');
            $table->index('user_id');
            $table->index('status');
        });

        DB::statement("ALTER TABLE `app_cmspro_domainmanager_api_tokens` COMMENT '子域名受限API令牌表'");
    }

    /**
     * 回滚迁移：删除令牌表
     */
    public function down(): void
    {
        Schema::dropIfExists('app_cmspro_domainmanager_api_tokens');
    }
};