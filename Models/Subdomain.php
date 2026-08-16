<?php

namespace App\Apps\CmsproDomainmanager\Models;

use Illuminate\Database\Eloquent\Model;

class Subdomain extends Model
{
    protected $table = 'app_cmspro_domainmanager_subdomains';

    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    protected $fillable = [
        'domain_id',
        'prefix',
        'full_domain',
        'user_id',
        'price',
        'status',
        'is_premium',
        'dns_provider_subdomain_id',
        'dns_provider_domain_id',
        'dns_provider_status',
        'expired_at',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'status' => 'integer',
        'is_premium' => 'integer',
        'expired_at' => 'datetime:Y-m-d H:i:s',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    public function domain()
    {
        return $this->belongsTo(Domain::class, 'domain_id');
    }

    public function user()
    {
        return $this->belongsTo(\App\Models\User::class, 'user_id');
    }

    public function dnsRecords()
    {
        return $this->hasMany(DnsRecord::class, 'subdomain_id');
    }
}
