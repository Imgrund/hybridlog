<?php

declare(strict_types=1);

namespace App\Garmin;

/**
 * Where the sets of the last four weeks went, as opposing halves of the
 * body. Counted from recorded sets only: a circuit session says how hard it
 * was, not which way it pulled.
 *
 * A set counts for a side as strongly as it loads that side's most loaded
 * zone, the same fractional counting the weekly corridor uses. A bench press
 * is one pushing set that way, not the sum of chest, shoulder and triceps.
 */
final class MuscleBalance
{
    public const DAYS = 28;

    private const UPPER = ['CHEST', 'UPPER_BACK', 'FRONT_DELTOIDS', 'BACK_DELTOIDS', 'TRAPEZIUS', 'BICEPS', 'TRICEPS', 'FOREARM'];

    private const LOWER = ['QUADRICEPS', 'HAMSTRING', 'GLUTEAL', 'CALVES', 'ABDUCTORS'];

    /**
     * Null below what the lower end of the corridor asks of a single zone
     * over the same weeks. With fewer sets than that one session decides
     * every ratio, and the bars would describe a day instead of a month.
     *
     * @return array{sets: int, pairs: array<string, array{0: float, 1: float}>}|null
     */
    public static function from(array $timeline): ?array
    {
        $limits = SessionOutlook::limits();
        $sides = [
            'push_pull' => [$limits['push'], $limits['pull']],
            'quads_hamstrings' => [['QUADRICEPS'], ['HAMSTRING']],
            'upper_lower' => [self::UPPER, self::LOWER],
        ];

        $since = MuscleFreshness::anchor(date('Y-m-d', strtotime('-'.self::DAYS.' days', $timeline['now'])));
        $moves = [];
        // A session past midnight stands in the timeline once per day.
        foreach (array_column($timeline['sessions'], null, 'id') as $session) {
            foreach ($session['anchor'] >= $since ? $session['moves'] : [] as $move => $count) {
                $moves[$move] = ($moves[$move] ?? 0) + $count;
            }
        }

        $sets = array_sum($moves);
        if ($sets < config('muscle_map.weekly_set_corridor.low') * self::DAYS / 7) {
            return null;
        }

        $count = static function (array $zones) use ($moves): float {
            $total = 0.0;
            foreach ($moves as $move => $n) {
                $weights = array_intersect_key(MuscleFreshness::weights($move), array_flip($zones));
                $total += $n * max([0.0, ...array_values($weights)]);
            }

            return round($total, 1);
        };

        return [
            'sets' => $sets,
            'pairs' => array_map(static fn (array $pair): array => array_map($count, $pair), $sides),
        ];
    }
}
