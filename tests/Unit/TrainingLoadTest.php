<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Garmin\TrainingLoad;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Tests\TestCase;

/**
 * The ratio of a week to the four around it, when the watch does not bring
 * its own. A plate, a morning push and an alert all read it, so a slip in the
 * arithmetic sends an athlete a warning on their phone.
 */
class TrainingLoadTest extends TestCase
{
    /** @return list<string> the last $days days, oldest first */
    private function days(int $days): array
    {
        return array_map(
            fn (int $back): string => CarbonImmutable::today()->subDays($back)->toDateString(),
            range($days - 1, 0),
        );
    }

    /** @return array<string, float> the same load on each of the last $days days */
    private function steady(int $days, float $load = 50.0): array
    {
        return array_fill_keys($this->days($days), $load);
    }

    private function garmin(int $daysAgo, float $ratio): object
    {
        return (object) [
            'date' => CarbonImmutable::today()->subDays($daysAgo)->toDateString(),
            'acwr' => $ratio, 'acute_load' => 400.0, 'chronic_load' => 380.0,
        ];
    }

    public function test_the_same_load_every_day_is_a_ratio_of_one(): void
    {
        $ratio = app(TrainingLoad::class)->acwr(new Collection, $this->steady(60));

        $this->assertSame(1.0, $ratio['value']);
        $this->assertSame(350.0, $ratio['acute']);
        $this->assertSame(350.0, $ratio['chronic']);
    }

    public function test_a_log_younger_than_four_weeks_has_no_ratio_yet(): void
    {
        $load = app(TrainingLoad::class);

        $this->assertNull($load->acwr(new Collection, $this->steady(TrainingLoad::CHRONIC_DAYS - 1))['value']);
        $this->assertSame(1.0, $load->acwr(new Collection, $this->steady(TrainingLoad::CHRONIC_DAYS))['value']);
    }

    public function test_a_ratio_the_watch_stopped_delivering_does_not_speak_for_today(): void
    {
        $load = app(TrainingLoad::class);

        $this->assertSame('garmin', $load->acwr(new Collection([$this->garmin(6, 1.4)]), $this->steady(60))['source']);
        $this->assertSame('computed', $load->acwr(new Collection([$this->garmin(7, 1.4)]), $this->steady(60))['source']);
    }

    public function test_the_course_ends_on_the_ratio_of_the_plate(): void
    {
        $load = app(TrainingLoad::class);
        $dailyLoad = array_map(fn (int $i): float => 20.0 + $i % 9 * 15, array_flip($this->days(60)));
        $axis = $this->days(30);

        foreach ([new Collection, new Collection([$this->garmin(3, 1.31), $this->garmin(0, 1.22)])] as $status) {
            $course = $load->acwrCourse($status, $dailyLoad, $axis);
            $plate = $load->acwr($status, $dailyLoad);

            $this->assertCount(30, $course);
            $this->assertSame(array_slice($plate, 0, 3), array_slice(end($course), 0, 3));
        }
    }
}
