<?php

namespace App\Services;

use Closure;
use Illuminate\Support\Facades\Cache;

class DashboardMetricsCache
{
    private const VERSION_KEY = 'foodflow:dashboard_metrics:version';

    private const TTL_SECONDS = 60;

    /**
     * Ambil atau hitung agregat dashboard dengan TTL singkat & version-key invalidation
     * (aman untuk cache driver file maupun array tanpa butuh cache tags).
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function remember(string $scope, Closure $callback): mixed
    {
        $version = (int) Cache::get(self::VERSION_KEY, 1);
        $key = "foodflow:dashboard_metrics:v{$version}:{$scope}";

        return Cache::remember($key, self::TTL_SECONDS, $callback);
    }

    /**
     * Invalidasi seluruh cache agregat dashboard secara instan.
     */
    public static function invalidate(): void
    {
        $current = (int) Cache::get(self::VERSION_KEY, 1);
        Cache::forever(self::VERSION_KEY, $current + 1);
    }
}
