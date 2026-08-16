<?php

namespace App\Apps\CmsproDomainmanager\Models;

use Illuminate\Database\Eloquent\Model;

class Domain extends Model
{
    protected $table = 'app_cmspro_domainmanager_domains';

    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    protected $fillable = [
        'domain',
        'description',
        'remark',
        'status',
        'dns_provider',
        'dns_provider_domain_id',
        'ns_servers',
        'apply_count',
        'max_subdomains',
        'default_price',
    ];

    protected $casts = [
        'status' => 'integer',
        'apply_count' => 'integer',
        'max_subdomains' => 'integer',
        'default_price' => 'float',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    public function subdomains()
    {
        return $this->hasMany(Subdomain::class, 'domain_id');
    }

    public function blacklist()
    {
        return $this->hasMany(Blacklist::class, 'domain_id');
    }

    public function priceRules()
    {
        return $this->hasMany(PriceRule::class, 'domain_id');
    }
}
