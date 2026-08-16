<?php

namespace App\Apps\CmsproDomainmanager\Models;

use Illuminate\Database\Eloquent\Model;

class WordLibrary extends Model
{
    protected $table = 'app_cmspro_domainmanager_word_libraries';

    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    protected $fillable = [
        'category',
        'word',
        'status',
    ];

    protected $casts = [
        'status' => 'integer',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];
}
