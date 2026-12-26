<?php

declare(strict_types=1);

namespace App\Garmin;

/**
 * What stands out across the zones, each finding with the zone it is about.
 * A finding that is not remarkable is absent from the result.
 */
final class MuscleHighlights
{
    /** A gap this long is a pattern worth naming, not a rest day. */
    private const QUIET_AFTER_DAYS = 10;

    /**
     * Half as much again as the week before. Below that a zone moves with
     * whichever session happened to fall on the edge of the window.
     */
    private const RISE_FROM = 1.5;

    /**
     * What the week before has to hold for a rise to mean anything, as a
     * share of the hardest zone-day: against an empty week every session is
     * a record.
     */
    private const RISE_BASE = 0.2;

    /**
     * @param  array<string, array<string, mixed>>  $zones  as BodyMap builds them
     * @param  array{low: int, high: int}  $corridor
     * @return array{pause?: array{zone: string, days: int}, under?: array{zone: string, sets: float, zones: int}, over?: array{zone: string, sets: float, zones: int}, rise?: array{zone: string, percent: int}}
     */
    public static function from(array $zones, array $timeline, array $corridor): array
    {
        $known = array_filter($zones, static fn (array $zone): bool => $zone['hasData']);

        return array_filter([
            'pause' => self::pause($known),
            'under' => self::outside($known, static fn (float $sets): bool => $sets < $corridor['low']),
            'over' => self::outside($known, static fn (float $sets): bool => $sets > $corridor['high'], loudest: true),
            'rise' => self::rise(array_keys($known), $timeline),
        ]);
    }

    private static function pause(array $zones): ?array
    {
        $days = array_map(static fn (array $zone): int => $zone['daysSince'], $zones);
        arsort($days);
        $zone = array_key_first($days);

        return $zone !== null && $days[$zone] >= self::QUIET_AFTER_DAYS
            ? ['zone' => $zone, 'days' => $days[$zone]]
            : null;
    }

    /**
     * Zones on one side of the weekly set corridor. Silent in a week without
     * a single recorded set: runs and circuits carry none, so every zone
     * would read as neglected by an athlete who trained all week.
     */
    private static function outside(array $zones, callable $isOutside, bool $loudest = false): ?array
    {
        $sets = array_map(static fn (array $zone): float => (float) $zone['windows'][7]['sets'], $zones);
        if (array_sum($sets) <= 0.0) {
            return null;
        }

        $outside = array_filter($sets, $isOutside);
        $loudest ? arsort($outside) : asort($outside);
        $zone = array_key_first($outside);

        return $zone === null ? null : ['zone' => $zone, 'sets' => $outside[$zone], 'zones' => count($outside)];
    }

    /**
     * Two whole weeks against each other, today included in the first. Not
     * the seven-day window of the zone detail: that one reaches back to the
     * same weekday and would count its session into both weeks.
     *
     * @param  list<string>  $zones
     */
    private static function rise(array $zones, array $timeline): ?array
    {
        $today = MuscleFreshness::anchor(date('Y-m-d', $timeline['now']));
        $weeks = [[], []];
        foreach ($timeline['sessions'] as $session) {
            $week = intdiv(max(0, (int) round(($today - $session['anchor']) / 86400)), 7);
            foreach ($week < 2 ? $session['zones'] : [] as $zone => $points) {
                $weeks[$week][$zone] = ($weeks[$week][$zone] ?? 0.0) + $points;
            }
        }

        $rises = [];
        foreach ($zones as $zone) {
            $before = $weeks[1][$zone] ?? 0.0;
            if ($before >= self::RISE_BASE * $timeline['ceiling'] && $before > 0) {
                $rises[$zone] = ($weeks[0][$zone] ?? 0.0) / $before;
            }
        }
        arsort($rises);
        $zone = array_key_first($rises);

        return $zone !== null && $rises[$zone] >= self::RISE_FROM
            ? ['zone' => $zone, 'percent' => (int) round(100 * ($rises[$zone] - 1))]
            : null;
    }
}
