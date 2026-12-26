<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Garmin\TrainingLoad;
use App\View\Dashboard\LoadArea;
use Tests\TestCase;

/**
 * How the load tab sorts training by the kind of stimulus it was: which
 * sessions the training-effect card counts, on which step, and what goes
 * into the strength load of a week.
 */
class StimulusChartTest extends TestCase
{
    /** One activity row in the shape the mirror hands over. */
    private function activity(int $ago, string $type, ?float $load = null, ?float $aerobic = null, ?float $anaerobic = null): object
    {
        return (object) [
            'date' => now()->subDays($ago)->toDateString(),
            'type_key' => $type,
            'name' => null,
            'duration_s' => 1800.0,
            'avg_hr' => 130,
            'training_load' => $load,
            'aerobic_te' => $aerobic,
            'anaerobic_te' => $anaerobic,
        ];
    }

    /** @param  list<object>  $activities */
    private function area(int $range, array $activities): array
    {
        $activities = collect($activities);

        return app(LoadArea::class)->build(
            $range, app(TrainingLoad::class)->series($activities, 365), collect(), collect(), $activities, collect(), collect(),
        );
    }

    public function test_a_zero_training_effect_is_a_reading_and_only_a_missing_one_drops_out(): void
    {
        $effect = $this->area(30, [
            // A walk that asked nothing of either system. Measured, not missing.
            $this->activity(3, 'walking', 5, 0.0, 0.0),
            $this->activity(2, 'running', 90, null, 1.2),
            $this->activity(1, 'running', 90, 3.4, null),
        ])['effect'];

        $this->assertCount(1, $effect['sessions']);
        $this->assertSame([[0], [], [], [], [], []], $effect['aerobic']);
        $this->assertSame([[0], [], [], [], [], []], $effect['anaerobic']);
    }

    public function test_every_session_of_the_window_is_counted_once_per_system(): void
    {
        $effect = $this->area(30, [
            // One day before the window.
            $this->activity(30, 'running', 90, 3.0, 0.5),
            $this->activity(29, 'running', 90, 3.9, 0.5),
            $this->activity(9, 'hiit', 90, 4.0, 2.5),
            // Off the scale Firstbeat prints: still its top step.
            $this->activity(8, 'multi_sport', 90, 5.0, 5.4),
        ])['effect'];

        $steps = fn (string $system): array => array_map(count(...), $effect[$system]);
        $this->assertSame([0, 0, 0, 1, 1, 1], $steps('aerobic'));
        $this->assertSame([1, 0, 1, 0, 0, 1], $steps('anaerobic'));
    }

    public function test_the_strength_load_of_a_week_takes_lifting_and_circuits_and_nothing_else(): void
    {
        $weeks = $this->area(30, [
            $this->activity(7, 'strength_training', 200),
            $this->activity(7, 'hiit', 300),
            $this->activity(7, 'running', 100),
            $this->activity(7, 'pilates', 50),
            // Half of it was running, so it is no measure of lifting.
            $this->activity(7, 'multi_sport', 250),
            $this->activity(7, 'strength_training', null),
        ])['weeks']['weeks'];

        $this->assertSame([500, 0], array_column($weeks, 'strength'));
    }
}
