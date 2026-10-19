<?php

namespace App\Apps\CmsproDomainmanager\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 子域名受限 API 令牌
 */
class ApiToken extends Model
{
    /** 状态：已吊销 */
    public const STATUS_REVOKED = 0;

    /** 状态：有效 */
    public const STATUS_ACTIVE = 1;

    protected $table = 'app_cmspro_domainmanager_api_tokens';

    protected $primaryKey = 'id';

    public $timestamps = true;

    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    protected $fillable = [
        'subdomain_id',
        'user_id',
        'provider',
        'domain',
        'subname',
        'token_id',
        'token_name',
        'token_secret',
        'status',
        'last_issued_at',
    ];

    protected $casts = [
        'subdomain_id' => 'integer',
        'user_id' => 'integer',
        'status' => 'integer',
        'last_issued_at' => 'datetime:Y-m-d H:i:s',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    /**
     * 所属子域名
     */
    public function subdomain(): BelongsTo
    {
        return $this->belongsTo(Subdomain::class, 'subdomain_id');
    }
}
