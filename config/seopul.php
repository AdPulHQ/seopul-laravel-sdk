<?php

declare(strict_types=1);

return [

    'domain_key' => (string) env('SEOPUL_DOMAIN_KEY', ''),

    'prefix_path' => (string) env('SEOPUL_PREFIX_PATH', '/gposts'),

    'api_base_url' => (string) env('SEOPUL_API_BASE_URL', 'https://api.seopul.com'),

    'cache_ttl' => (int) env('SEOPUL_CACHE_TTL', 300),

    'connect_timeout' => (int) env('SEOPUL_CONNECT_TIMEOUT', 3),
    'timeout' => (int) env('SEOPUL_TIMEOUT', 8),

    'textlink_base_url' => (string) env('SEOPUL_TEXTLINK_BASE_URL', ''),
    'textlink_cache_ttl' => (int) env('SEOPUL_TEXTLINK_CACHE_TTL', 900),
    'textlink_connect_timeout' => (float) env('SEOPUL_TEXTLINK_CONNECT_TIMEOUT', 1.5),
    'textlink_timeout' => (float) env('SEOPUL_TEXTLINK_TIMEOUT', 3.0),

    'webhook_token' => (string) env('SEOPUL_WEBHOOK_TOKEN', ''),
];
