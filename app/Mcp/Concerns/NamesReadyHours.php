<?php

declare(strict_types=1);

namespace App\Mcp\Concerns;

use App\Garmin\MuscleTimeline;
use App\Garmin\SessionOutlook;

/** Forecasts of the body map for a chat, in the hours the dashboard prints. */
trait NamesReadyHours
{
    /** Null when there is nothing to wait for. */
    private function hour(array $timeline, int $freeAt): ?string
    {
        return $freeAt <= $timeline['now']
            ? null
            : MuscleTimeline::hour($timeline, $freeAt)->format('Y-m-d H:i');
    }

    /**
     * The card beside the figure: what can be trained now, and from when the
     * rest. The ready ones come first. A kind nobody measured says so, for
     * the same reason a zone does.
     *
     * @return array<string, array<string, mixed>>
     */
    private function readyFor(array $zones, array $timeline): array
    {
        $labels = SessionOutlook::labels();

        return collect(SessionOutlook::now($zones, $timeline))->mapWithKeys(fn (array $kind): array => [
            $kind['key'] => $kind['limit'] === null
                ? ['label' => $labels[$kind['key']], 'has_data' => false]
                : array_filter([
                    'label' => $labels[$kind['key']],
                    'ready' => $kind['freeAt'] <= $timeline['now'],
                    'recovers_at' => $this->hour($timeline, $kind['freeAt']),
                    'least_fresh_zone' => $kind['limit'],
                    'freshness' => $kind['freshness'],
                ], fn ($v) => $v !== null),
        ])->all();
    }
}
