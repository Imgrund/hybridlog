<?php

declare(strict_types=1);

namespace App\Garmin;

/**
 * What the loaded muscles leave room for, per kind of session.
 *
 * The kinds are read out of the weight matrix rather than defined beside
 * it: config/muscle_map.php names the exercises that stand for each one, so
 * a corrected weight moves the map and this answer together.
 */
final class SessionOutlook
{
    /**
     * A zone limits a session from this share of the session's strongest
     * weight on. That keeps what a press or a pull is felt in (triceps,
     * biceps) and leaves out the helpers (traps in a press, forearms in a
     * deadlift), which would otherwise hold back every kind at once.
     */
    private const LIMITS_FROM = 0.6;

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            'push' => __('Push'),
            'pull' => __('Pull'),
            'legs' => __('Legs'),
            'trunk' => __('Core'),
            'run' => __('Running'),
            'hiit' => __('HIIT'),
        ];
    }

    /**
     * The zones that limit each kind, strongest first.
     *
     * @return array<string, list<string>>
     */
    public static function limits(): array
    {
        return array_map(static function (array $kind): array {
            $weights = [];
            foreach ($kind as $table => $entries) {
                foreach ($entries as $entry) {
                    foreach (config("muscle_map.{$table}.{$entry}") as $zone => $weight) {
                        $weights[$zone] = max($weights[$zone] ?? 0.0, $weight);
                    }
                }
            }
            arsort($weights);
            $from = self::LIMITS_FROM * max($weights) - 1e-9;

            return array_keys(array_filter($weights, static fn (float $weight): bool => $weight >= $from));
        }, config('muscle_map.session_kinds'));
    }

    /**
     * Every kind with the zone that holds it back now and the moment none of
     * its zones does any more. The ready ones first, then by how long they
     * take; a kind none of whose zones was ever measured is unknown, not
     * ready, and closes the list.
     *
     * Evaluated for any other moment on the axis by limitAt() in
     * resources/js/muscle-insights.js.
     *
     * @param  array<string, array{hasData: bool, freshness?: int}>  $zones
     * @return list<array{key: string, zones: list<string>, limit: string|null, freshness: int|null, freeAt: int|null}>
     */
    public static function now(array $zones, array $timeline): array
    {
        $outlook = [];
        foreach (self::limits() as $key => $limits) {
            $readings = [];
            $freeAt = $timeline['now'];
            foreach ($limits as $zone) {
                if ($zones[$zone]['hasData'] ?? false) {
                    $readings[$zone] = $zones[$zone]['freshness'];
                    $freeAt = max($freeAt, MuscleTimeline::freeAt($timeline, $zone, MuscleFreshness::FREE_FROM, $timeline['now']));
                }
            }
            asort($readings);
            $limit = array_key_first($readings);

            $outlook[] = [
                'key' => $key,
                'zones' => $limits,
                'limit' => $limit,
                'freshness' => $limit === null ? null : $readings[$limit],
                'freeAt' => $limit === null ? null : $freeAt,
            ];
        }

        usort($outlook, static fn (array $a, array $b): int => [$a['freeAt'] ?? PHP_INT_MAX, -$a['freshness']] <=> [$b['freeAt'] ?? PHP_INT_MAX, -$b['freshness']]);

        return $outlook;
    }
}
