<?php

namespace App\Services;

use Closure;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProductCacheService
{

    public const TAG = 'products';

    protected string $store;

    public function __construct(?string $store = null)
    {

        $this->store = $store ?? (string) config('cache.default', 'redis');
    }

    public function remember(string $key, Closure $callback): mixed
    {
        $ttl = (int) config('inventory.cache_ttl', 300);

        return $this->taggedStore()->remember($key, $ttl, $callback);
    }

    public function flush(): void
    {
        $this->taggedStore()->flush();
    }

    public function safeRemember(string $key, Closure $callback): mixed
    {
        try {
            return $this->remember($key, $callback);
        } catch (Throwable $e) {
            Log::warning('Product cache unavailable; falling back to database.', [
                'key' => $key,
                'exception' => $e->getMessage(),
            ]);

            return $callback();
        }
    }

    protected function taggedStore(): CacheRepository
    {
        return Cache::store($this->store)->tags([self::TAG]);
    }
}
