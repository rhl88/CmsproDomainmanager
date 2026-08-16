<?php

namespace App\Apps\CmsproDomainmanager\Models;

use Illuminate\Database\Eloquent\Model;

class PriceRule extends Model
{
    protected $table = 'app_cmspro_domainmanager_price_rules';

    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    protected $fillable = [
        'domain_id',
        'prefix_pattern',
        'name',
        'price',
        'price_type',
        'status',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'status' => 'integer',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    public function domain()
    {
        return $this->belongsTo(Domain::class, 'domain_id');
    }
}
