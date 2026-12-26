<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Garmin\MuscleBalance;
use App\Garmin\MuscleFreshness;
use App\Garmin\MuscleHighlights;
use App\Garmin\SessionOutlook;
use Tests\TestCase;

/**
 * What the cards beside the figure conclude from the load model. Each of
 * these answers has a wrong neighbour that looks just as plausible on the
 * page: a muscle nobody measured reading as ready, a week of running
 * reading as sixteen neglected zones, one session reading as a balance.
 */
class MuscleInsightsTest extends TestCase
{
    private const CEILING = 1000.0;

    /** @param  list<array<string, mixed>>  $sessions */
    private function timeline(array $sessions = [], array $halfLife = []): array
    {
        return [
            'now' => strtotime('today 20:00'),
            'ceiling' => self::CEILING,
            'halfLife' => $halfLife + array_fill_keys(config('muscle_map.zones'), 24.0),
            'leadHours' => MuscleFreshness::LEAD_HOURS,
            'memoryHours' => MuscleFreshness::MEMORY_HOURS,
            'sessions' => array_map(fn (array $session, int $id): array => $session + [
                'id' => (string) $id,
                'at' => MuscleFreshness::anchor($session['day']),
                'anchor' => MuscleFreshness::anchor($session['day']),
                'moves' => [],
                'zones' => [],
            ], $sessions, array_keys($sessions)),
        ];
    }

    private function day(int $ago): string
    {
        return date('Y-m-d', strtotime("-{$ago} days"));
    }

    /**
     * Every zone known and unremarkable, except for what is passed in.
     *
     * @param  array<string, array<string, mixed>>  $changed
     */
    private function zones(array $changed = []): array
    {
        $zones = [];
        foreach (config('muscle_map.zones') as $zone) {
            $zones[$zone] = ($changed[$zone] ?? []) + [
                'hasData' => true,
                'freshness' => 100,
                'daysSince' => 2,
                'windows' => [7 => ['sets' => 12.0]],
            ];
        }

        return $zones;
    }

    /** @param  list<array<string, mixed>>  $outlook */
    private function kind(array $outlook, string $key): array
    {
        return array_find($outlook, fn (array $kind): bool => $kind['key'] === $key);
    }

    public function test_every_kind_of_session_is_named_and_limited_by_zones_of_the_map(): void
    {
        $limits = SessionOutlook::limits();

        $this->assertSame(array_keys(config('muscle_map.session_kinds')), array_keys($limits));
        $this->assertSame(array_keys($limits), array_keys(SessionOutlook::labels()));
        foreach ($limits as $kind => $zones) {
            $this->assertNotEmpty($zones, $kind);
            $this->assertSame([], array_diff($zones, config('muscle_map.zones')), $kind);
        }
    }

    public function test_the_least_recovered_zone_limits_and_the_slowest_one_sets_the_time(): void
    {
        // The chest carries more, the shoulder decays four times as slowly:
        // the first is what holds a press back, the second when it is over.
        $timeline = $this->timeline(
            [['day' => $this->day(0), 'zones' => ['CHEST' => 700.0, 'FRONT_DELTOIDS' => 600.0]]],
            ['CHEST' => 12.0, 'FRONT_DELTOIDS' => 48.0],
        );
        $push = $this->kind(SessionOutlook::now($this->zones([
            'CHEST' => ['freshness' => 38],
            'FRONT_DELTOIDS' => ['freshness' => 42],
        ]), $timeline), 'push');

        $this->assertSame('CHEST', $push['limit']);
        $this->assertSame(38, $push['freshness']);
        $slowest = MuscleFreshness::anchor($this->day(0)) + 48 * 3600 * log(600 / (self::CEILING * (1 - MuscleFreshness::FREE_FROM / 100)), 2);
        $this->assertEqualsWithDelta($slowest, $push['freeAt'], 1);
    }

    public function test_a_kind_nobody_measured_is_unknown_and_closes_the_list(): void
    {
        $trunk = SessionOutlook::limits()['trunk'];
        $outlook = SessionOutlook::now($this->zones(array_fill_keys($trunk, ['hasData' => false])), $this->timeline());

        $last = end($outlook);
        $this->assertSame('trunk', $last['key']);
        $this->assertNull($last['limit']);
        $this->assertNull($last['freeAt']);
    }

    public function test_an_ordinary_week_has_nothing_that_stands_out(): void
    {
        $this->assertSame([], MuscleHighlights::from(
            $this->zones(), $this->timeline(), config('muscle_map.weekly_set_corridor'),
        ));
    }

    public function test_a_week_without_recorded_sets_does_not_read_as_neglect(): void
    {
        $runs = array_fill_keys(config('muscle_map.zones'), ['windows' => [7 => ['sets' => 0.0]]]);

        $this->assertArrayNotHasKey('under', MuscleHighlights::from(
            $this->zones($runs), $this->timeline(), config('muscle_map.weekly_set_corridor'),
        ));
    }

    public function test_the_balance_counts_recorded_sets_of_four_weeks_once_per_side(): void
    {
        $timeline = $this->timeline([
            ['day' => $this->day(3), 'moves' => ['BENCH_PRESS' => 30, 'ROW' => 10]],
            ['day' => $this->day(5), 'moves' => []],
            ['day' => $this->day(MuscleBalance::DAYS + 1), 'moves' => ['ROW' => 50]],
        ]);
        // One session past midnight stands in the timeline on both days.
        $timeline['sessions'][] = ['anchor' => MuscleFreshness::anchor($this->day(2))] + $timeline['sessions'][0];

        $balance = MuscleBalance::from($timeline);

        $this->assertSame(40, $balance['sets']);
        $this->assertSame([30.0, 10.0], $balance['pairs']['push_pull']);
        $this->assertSame([0.0, 0.0], $balance['pairs']['quads_hamstrings']);
        $this->assertSame([40.0, 0.0], $balance['pairs']['upper_lower']);
    }

    public function test_too_few_sets_make_no_balance(): void
    {
        $this->assertNull(MuscleBalance::from($this->timeline([
            ['day' => $this->day(3), 'moves' => ['BENCH_PRESS' => 29, 'ROW' => 10]],
        ])));
    }
}
