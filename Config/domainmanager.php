<?php

return [
    'dns_provider_type' => env('DOMAIN_DNS_PROVIDER', 'dnspod'),
    'dnspod_api_key' => env('DOMAIN_DNSPOD_API_KEY', ''),
    'apply_need_review' => env('DOMAIN_APPLY_NEED_REVIEW', false),
    'default_price' => env('DOMAIN_DEFAULT_PRICE', 0),
    'apply_max_domains' => env('DOMAIN_APPLY_MAX_DOMAINS', 50),
];
