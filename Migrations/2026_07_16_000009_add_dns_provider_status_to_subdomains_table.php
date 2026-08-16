<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_cmspro_domainmanager_subdomains', function (Blueprint $table) {
            $table->string('dns_provider_status', 20)->default('ENABLE')->comment('DNS服务商侧状态: ENABLE/DISABLE/PAUSE')->after('dns_provider_domain_id');
        });
    }

    public function down(): void
    {
        Schema::table('app_cmspro_domainmanager_subdomains', function (Blueprint $table) {
            $table->dropColumn('dns_provider_status');
        });
    }
};
