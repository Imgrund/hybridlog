<?php

namespace App\Garmin;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Fitness/fatigue/form model (CTL/ATL/TSB) over Garmin's per-activity
 * training load, plus the acute:chronic workload ratio.
 *
 * CTL = 42-day EWMA of daily load, ATL = 7-day EWMA,
 * TSB = yesterday's CTL minus yesterday's ATL (classic PMC definition).
 */
class TrainingLoad
{
    /**
     * Exponential time constants in days. CTL_TC is public because the
     * display needs it: an EWMA started from zero reaches only 63 % of
     * its sustained level after one time constant, so the caller has to
     * know where the model stops warming up and starts measuring.
     */
    public const CTL_TC = 42.0;

    private const ATL_TC = 7.0;

    /** The two spans of the ratio when it has to be computed. */
    private const ACUTE_DAYS = 7;

    public const CHRONIC_DAYS = 28;

    /**
     * `modelStart` is the first day the model saw any load. Everything
     * before it is a zero the athlete never lived, and everything within
     * one CTL time constant after it is still the model filling up.
     *
     * @param  Collection  $activities  rows with ->date and ->training_load
     * @return array{dates: string[], ctl: float[], atl: float[], tsb: float[], dailyLoad: array<string,float>, modelStart: string|null}
     */
    public function series(Collection $activities, int $windowDays = 120): array
    {
        $dailyLoad = [];
        foreach ($activities as $a) {
            if ($a->date === null) {
                continue;
            }
            $dailyLoad[$a->date] = ($dailyLoad[$a->date] ?? 0.0) + (float) ($a->training_load ?? 0);
        }

        if ($dailyLoad === []) {
            return ['dates' => [], 'ctl' => [], 'atl' => [], 'tsb' => [], 'dailyLoad' => [], 'modelStart' => null];
        }

        $first = min(array_keys($dailyLoad));
        $start = now()->subDays($windowDays)->toDateString();
        $cursor = CarbonImmutable::parse(min($first, $start));
        $end = CarbonImmutable::now();

        $kCtl = 1 - exp(-1 / self::CTL_TC);
        $kAtl = 1 - exp(-1 / self::ATL_TC);

        $ctl = $atl = 0.0;
        $dates = $ctlSeries = $atlSeries = $tsbSeries = [];
        $prevCtl = $prevAtl = 0.0;

        while ($cursor->lte($end)) {
            $d = $cursor->toDateString();
            $load = $dailyLoad[$d] ?? 0.0;
            $prevCtl = $ctl;
            $prevAtl = $atl;
            $ctl += ($load - $ctl) * $kCtl;
            $atl += ($load - $atl) * $kAtl;

            if ($d >= $start) {
                $dates[] = $d;
                $ctlSeries[] = round($ctl, 1);
                $atlSeries[] = round($atl, 1);
                $tsbSeries[] = round($prevCtl - $prevAtl, 1);
            }
            $cursor = $cursor->addDay();
        }

        return [
            'dates' => $dates,
            'ctl' => $ctlSeries,
            'atl' => $atlSeries,
            'tsb' => $tsbSeries,
            'dailyLoad' => $dailyLoad,
            'modelStart' => $first,
        ];
    }

    /**
     * ACWR: prefer Garmin's own acute/chronic values, fall back to a
     * 7-day sum vs. 28-day weekly average from per-activity load.
     *
     * @return array{value: float|null, source: string, acute: float|null, chronic: float|null}
     */
    public function acwr(Collection $trainingStatus, array $dailyLoad): array
    {
        $latest = self::latestRatio($trainingStatus);

        return $latest !== null
            ? self::garminRatio($latest) + ['source' => 'garmin']
            : self::computedRatios($dailyLoad, [now()->toDateString()])[0] + ['source' => 'computed'];
    }

    /**
     * Garmin's newest ratio while it still speaks about the acute load. One
     * older than the acute span is about a week that is over, as on a mirror
     * whose watch stopped delivering it.
     */
    public static function latestRatio(Collection $trainingStatus): ?object
    {
        return $trainingStatus
            ->where('date', '>', now()->subDays(self::ACUTE_DAYS)->toDateString())
            ->filter(fn (object $row): bool => (bool) $row->acwr)
            ->sortBy('date')
            ->last();
    }

    /**
     * The ratio on each of these days, one slot per day.
     *
     * All of them from the source acwr() reads today's from: a course that
     * changed its rule halfway would draw the change as training.
     *
     * @param  list<string>  $dates  consecutive days, oldest first
     * @return list<array{value: float|null, acute: float|null, chronic: float|null}>
     */
    public function acwrCourse(Collection $trainingStatus, array $dailyLoad, array $dates): array
    {
        if (self::latestRatio($trainingStatus) === null) {
            return self::computedRatios($dailyLoad, $dates);
        }
        $measured = $trainingStatus->filter(fn (object $row): bool => (bool) $row->acwr)->keyBy('date');

        return array_map(fn (string $date): array => isset($measured[$date])
            ? self::garminRatio($measured[$date])
            : ['value' => null, 'acute' => null, 'chronic' => null], $dates);
    }

    /** @return array{value: float, acute: float|null, chronic: float|null} */
    private static function garminRatio(object $row): array
    {
        return [
            'value' => round((float) $row->acwr, 2),
            'acute' => $row->acute_load !== null ? (float) $row->acute_load : null,
            'chronic' => $row->chronic_load !== null ? (float) $row->chronic_load : null,
        ];
    }

    /**
     * Seven days against the weekly average of twenty-eight. A log younger
     * than those four weeks has no chronic base yet: dividing by the empty
     * weeks would call every first week four times too steep.
     *
     * @param  array<string, float>  $dailyLoad
     * @param  non-empty-list<string>  $dates  consecutive days, oldest first
     * @return non-empty-list<array{value: float|null, acute: float, chronic: float|null}>
     */
    private static function computedRatios(array $dailyLoad, array $dates): array
    {
        $first = $dailyLoad === [] ? null : min(array_keys($dailyLoad));
        $cursor = CarbonImmutable::parse($dates[0])->subDays(self::CHRONIC_DAYS - 1);
        $loads = [];
        for ($i = 1 - self::CHRONIC_DAYS; $i < count($dates); $i++) {
            $loads[$cursor->toDateString()] = $dailyLoad[$cursor->toDateString()] ?? 0.0;
            $cursor = $cursor->addDay();
        }
        $days = array_keys($loads);
        $loads = array_values($loads);

        return array_map(function (int $i) use ($loads, $days, $first): array {
            $acute = array_sum(array_slice($loads, $i + self::CHRONIC_DAYS - self::ACUTE_DAYS, self::ACUTE_DAYS));
            $chronic = array_sum(array_slice($loads, $i, self::CHRONIC_DAYS)) * self::ACUTE_DAYS / self::CHRONIC_DAYS;
            $based = $first !== null && $first <= $days[$i] && $chronic > 0;

            return [
                'value' => $based ? round($acute / $chronic, 2) : null,
                'acute' => round($acute, 1),
                'chronic' => $based ? round($chronic, 1) : null,
            ];
        }, array_keys($dates));
    }

    /** The corridor the ratio is meant to stay in, both edges inside. */
    public const ACWR_CORRIDOR = [0.8, 1.3];

    /** Above this the ratio counts as critical; named so alert texts can quote it. */
    public const ACWR_CRITICAL = 1.5;

    public static function acwrStatus(?float $acwr): string
    {
        return match (true) {
            $acwr === null => 'unknown',
            $acwr < self::ACWR_CORRIDOR[0] => 'detraining',
            $acwr <= self::ACWR_CORRIDOR[1] => 'good',
            $acwr <= self::ACWR_CRITICAL => 'warning',
            default => 'critical',
        };
    }

    /**
     * Ready words for each ratio status. They live next to the thresholds
     * they describe because every surface that prints the ratio must speak
     * the same vocabulary, and two places deriving it separately is how
     * they drift apart.
     *
     * @return array<string, string>
     */
    public static function acwrWords(): array
    {
        return [
            'good' => __('In the corridor'), 'warning' => __('Upper edge'),
            'critical' => __('Too steep'), 'detraining' => __('Underloaded'),
            'unknown' => __('No value'),
        ];
    }
}
