<?php

namespace App\Apps\CmsproDomainmanager\Models;

use Illuminate\Database\Eloquent\Model;

class DnsRecord extends Model
{
    protected $table = 'app_cmspro_domainmanager_dns_records';

    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    protected $fillable = [
        'subdomain_id',
        'record_type',
        'name',
        'value',
        'ttl',
        'priority',
        'dns_provider_record_id',
        'status',
    ];

    protected $casts = [
        'ttl' => 'integer',
        'priority' => 'integer',
        'status' => 'integer',
        'dns_provider_record_id' => 'integer',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    public function subdomain()
    {
        return $this->belongsTo(Subdomain::class, 'subdomain_id');
    }
}
