<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_cmspro_domainmanager_domains') && !Schema::hasColumn('app_cmspro_domainmanager_domains', 'default_price')) {
            Schema::table('app_cmspro_domainmanager_domains', function (Blueprint $table) {
                $table->decimal('default_price', 10, 2)->default(0.00)->after('max_subdomains')->comment('默认注册费用，0为免费');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('app_cmspro_domainmanager_domains', 'default_price')) {
            Schema::table('app_cmspro_domainmanager_domains', function (Blueprint $table) {
                $table->dropColumn('default_price');
            });
        }
    }
};
