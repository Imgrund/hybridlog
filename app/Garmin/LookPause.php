<?php

declare(strict_types=1);

namespace App\Garmin;

use Illuminate\Support\Facades\Cache;

/**
 * Keeps garmin:look away from Garmin for a while after a run has failed.
 *
 * An expired session would otherwise be tried every quarter of an hour, and
 * a throttled address stays throttled for as long as somebody keeps asking.
 * Every run leaves its mark here, whoever started it: the throttle belongs
 * to the address and not to the run that met it. Only the looks ask. The
 * fixed times and whoever presses refresh go ahead regardless, and a run of
 * theirs that ends well is what ends a pause early.
 */
class LookPause
{
    private const HOURS = 2;

    /** Whether to leave this athlete alone, for a reason of their own or everybody's. */
    public function holds(int $tenant): bool
    {
        return Cache::has($this->key($tenant)) || Cache::has($this->key());
    }

    /** Null for everybody, which is what a throttled address means. */
    public function begin(?int $tenant = null): void
    {
        Cache::put($this->key($tenant), true, now()->addHours(self::HOURS));
    }

    public function end(int $tenant): void
    {
        Cache::forget($this->key($tenant));
        Cache::forget($this->key());
    }

    private function key(?int $tenant = null): string
    {
        return 'garmin:look:pause:'.($tenant ?? 'all');
    }
}
