<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Garmin\MuscleFreshness;
use App\Garmin\MuscleTimeline;
use App\View\Components\BodyMap;
use Illuminate\Support\Collection;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * The decay model exists twice: PHP computes the reading the page prints
 * and the chat quotes, JavaScript computes every other moment on the time
 * axis. At `now` the two describe the same body, so they have to agree on
 * every zone, or the figure would change colour the first time somebody
 * touches the axis. The same holds for what the cards beside it conclude
 * from the model, and for the days the ledger is painted with.
 */
class MuscleTimelineTest extends TestCase
{
    /** @return array{Collection<int, object>, Collection<int, object>} */
    private function history(): array
    {
        $activity = fn (int $id, string $type, string $ago, float $load): object => (object) [
            'id' => $id,
            'type_key' => $type,
            'name' => null,
            'date' => date('Y-m-d', strtotime($ago)),
            'start_local' => date('Y-m-d\TH:i:s', strtotime($ago)),
            'duration_s' => 3300.0,
            'training_load' => $load,
        ];
        $activities = collect([
            $activity(1, 'strength_training', '-40 days', 140.0),
            $activity(2, 'hiit', '-20 days', 180.0),
            // One on either side of where the seven-day window begins.
            $activity(3, 'running', '-8 days', 90.0),
            $activity(4, 'hiit', '-7 days', 120.0),
            $activity(5, 'strength_training', '-3 days', 130.0),
            $activity(6, 'hiit', '-1 days', 150.0),
            $activity(7, 'running', '-2 hours', 60.0),
        ]);

        $sets = $activities->whereIn('id', [1, 5])->flatMap(fn (object $a) => array_map(fn (int $i): object => (object) [
            'activity_id' => $a->id,
            'activity_date' => $a->date,
            'activity_start' => $a->start_local,
            'start_local' => $a->start_local,
            'exercise_category' => $i % 2 ? 'SQUAT' : 'BENCH_PRESS',
            'exercise_name' => null,
            'weight_g' => 70_000.0,
            'reps' => 8,
            'duration_s' => 40.0,
        ], range(1, 8)));

        return [$sets, $activities];
    }

    private function model(): array
    {
        return app(MuscleFreshness::class)->compute(...$this->history());
    }

    private function map(?array $model = null): BodyMap
    {
        $model ??= $this->model();

        return new BodyMap(
            freshness: $model['zones'],
            volumeCeiling: $model['volumeCeiling'],
            timeline: $model['timeline'],
        );
    }

    /** @return array{zones: array<string, array<string, mixed>>, kinds: list<array{zone: string, freshness: int, freeAt: float}>} */
    private function inTheBrowser(BodyMap $map): array
    {
        $node = (new ExecutableFinder)->find('node');
        if ($node === null) {
            $this->markTestSkipped('Node is what runs the other half of this comparison.');
        }

        $model = 'file://'.resource_path('js/muscle-model.js');
        $insights = 'file://'.resource_path('js/muscle-insights.js');
        $process = new Process([$node, '--input-type=module', '-e', <<<JS
            import { readFileSync } from 'node:fs';
            import { bandOf, fillOf, freeAt, freshnessOf, loadAt } from '{$model}';
            import { freeTimes, limitAt, weekAt } from '{$insights}';
            const { timeline, scale, ledger, kinds } = JSON.parse(readFileSync(0, 'utf8'));
            const { now } = timeline;
            const zones = Object.fromEntries(Object.keys(ledger).map((zone) => {
                const freshness = freshnessOf(loadAt(timeline, zone, now));
                return [zone, {
                    freshness,
                    fill: fillOf(scale, 100 - freshness),
                    band: bandOf(scale, freshness),
                    free: freeAt(timeline, zone, 90, now),
                    week: weekAt(timeline, zone, now),
                    days: ledger[zone].map((at) => loadAt(timeline, zone, at)),
                }];
            }));
            const free = freeTimes(timeline, Object.keys(zones), scale.freeFrom, now);
            console.log(JSON.stringify({ zones, kinds: kinds.map((kind) => limitAt(kind, zones, free)) }));
            JS]);
        $process->setInput(json_encode($map->state() + [
            'ledger' => array_map(fn (array $days): array => array_column($days, 'at'), $map->ledger),
            'kinds' => array_column($map->outlook, 'zones'),
        ]));
        $process->mustRun();

        return json_decode($process->getOutput(), true);
    }

    public function test_the_browser_reads_the_same_body_at_now_as_the_server(): void
    {
        $model = $this->model();
        $map = $this->map($model);
        $browser = $this->inTheBrowser($map)['zones'];

        $loaded = 0;
        foreach (array_filter($map->zones, fn (array $zone) => $zone['hasData']) as $key => $zone) {
            $this->assertSame($zone['freshness'], $browser[$key]['freshness'], "{$key}: freshness");
            $this->assertSame($zone['fill'], $browser[$key]['fill'], "{$key}: colour");
            $this->assertSame($zone['band'], $browser[$key]['band'], "{$key}: reading");
            // What a chat is told, by get-muscle-map-tool.
            $recoversAt = $model['zones'][$key]['recoversAt'];
            if ($recoversAt !== null) {
                $this->assertEqualsWithDelta(
                    strtotime($recoversAt), $browser[$key]['free'], 120, "{$key}: back at 90 %",
                );
            }
            $loaded += $zone['freshness'] < 100 ? 1 : 0;
        }

        // Agreement on sixteen untouched zones would prove nothing.
        $this->assertGreaterThan(5, $loaded);
    }

    public function test_the_cards_conclude_the_same_from_it_as_the_server(): void
    {
        $map = $this->map();
        $browser = $this->inTheBrowser($map);

        foreach ($map->ledger as $key => $days) {
            $week = $map->zones[$key]['windows'][7];
            foreach (['volume', 'sets', 'measuredShare'] as $figure) {
                $this->assertEquals($week[$figure], $browser['zones'][$key]['week'][$figure], "{$key}: {$figure} of the week");
            }
            $this->assertSame(
                array_column($week['sessions'], 'share'),
                array_column($browser['zones'][$key]['week']['sessions'], 'share'),
                "{$key}: what loaded it",
            );
            foreach ($days as $i => $day) {
                $this->assertEqualsWithDelta($day['load'], $browser['zones'][$key]['days'][$i], 0.01, "{$key}: day {$i}");
            }
        }

        foreach ($map->outlook as $i => $kind) {
            $this->assertSame($kind['limit'], $browser['kinds'][$i]['zone'], $kind['key']);
            $this->assertSame($kind['freshness'], $browser['kinds'][$i]['freshness'], $kind['key']);
            $this->assertEqualsWithDelta($kind['freeAt'], $browser['kinds'][$i]['freeAt'], 1, $kind['key']);
        }
        $this->assertGreaterThan($map->timeline['now'], max(array_column($map->outlook, 'freeAt')), 'somebody has to wait');
    }

    public function test_the_axis_carries_whole_days_and_every_session_that_still_shows_on_it(): void
    {
        $timeline = app(MuscleFreshness::class)->compute(...$this->history())['timeline'];

        $this->assertCount(MuscleTimeline::PAST_DAYS + 1 + MuscleTimeline::AHEAD_DAYS, $timeline['days']);
        foreach ([...$timeline['days'], $timeline['from'], $timeline['to']] as $day) {
            $this->assertSame('00:00', date('H:i', $day));
        }
        $this->assertGreaterThan($timeline['from'], $timeline['now']);
        $this->assertLessThan($timeline['to'], $timeline['now']);

        // The one from 40 days ago has decayed to nothing long before the
        // axis begins; the one from 20 days ago still tints its left edge.
        $this->assertSame(['2', '3', '4', '5', '6', '7'], array_column($timeline['sessions'], 'id'));
        $this->assertSame([false, false, false, true, false, false], array_column($timeline['sessions'], 'measured'));
    }

    public function test_an_empty_mirror_has_no_axis(): void
    {
        $this->assertNull(app(MuscleFreshness::class)->compute(collect(), collect())['timeline']);
    }
}
