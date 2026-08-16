<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('app_cmspro_domainmanager_subdomains', 'dns_provider_domain_id')) {
            return;
        }

        Schema::table('app_cmspro_domainmanager_subdomains', function (Blueprint $table) {
            $table->string('dns_provider_domain_id', 100)->nullable()->after('dns_provider_subdomain_id')->comment('DNS服务商侧的域名ID（用于DNS管理）');
        });
    }

    public function down(): void
    {
        Schema::table('app_cmspro_domainmanager_subdomains', function (Blueprint $table) {
            $table->dropColumn('dns_provider_domain_id');
        });
    }
};
