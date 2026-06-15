<?php

return [

    'low_stock_threshold' => env('INVENTORY_LOW_STOCK_THRESHOLD', 10),

    'cache_ttl' => (int) min(86400, max(1, env('INVENTORY_CACHE_TTL', 300))),

    'default_page_size' => 15,

    'rate_limit' => (int) min(1000, max(1, env('API_RATE_LIMIT', 60))),

    'login_max_attempts' => 5,

    'login_decay_seconds' => 60,

    'max_suppliers' => 100,

];
