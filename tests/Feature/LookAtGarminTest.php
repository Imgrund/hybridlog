<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Console\Commands\FetchGarminCommand;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Tests\TestCase;

/**
 * The look at Garmin every quarter of an hour. What it finds is decided in
 * fetcher/fetch.py; the promise kept here is that it leans on Garmin no
 * more than it has to.
 */
class LookAtGarminTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $second;

    protected function setUp(): void
    {
        parent::setUp();

        config(['garmin.fetch.command' => 'python fetch.py']);
        $this->connectGarmin($this->owner = $this->athlete());
        $this->connectGarmin($this->second = User::factory()->create());
    }

    private function assertRuns(int $times): void
    {
        Process::assertRanTimes(fn ($process): bool => str_contains($process->command, 'fetch.py'), $times);
    }

    public function test_it_looks_first_for_everybody_who_is_connected(): void
    {
        Process::fake();

        $this->artisan('garmin:look')->assertSuccessful();

        foreach ([$this->owner, $this->second] as $athlete) {
            Process::assertRan("python fetch.py --tenant={$athlete->id} --days=2 --only-if=activity");
        }
    }

    public function test_a_throttle_met_by_any_run_keeps_the_looks_away_for_everybody(): void
    {
        Process::fake(['*' => Process::sequence()
            ->push(Process::result(exitCode: FetchGarminCommand::RATE_LIMITED))
            ->whenEmpty(Process::result())]);

        $this->artisan('garmin:fetch-all')->assertFailed();
        $this->artisan('garmin:look')->assertSuccessful();
        $this->assertRuns(1);

        $this->travel(3)->hours();
        $this->artisan('garmin:look')->assertSuccessful();
        $this->assertRuns(3);
    }

    public function test_a_look_that_failed_or_hung_holds_up_nobody_else(): void
    {
        $hung = 0;
        Process::fake([
            "*--tenant={$this->owner->id} *" => function () use (&$hung) {
                $hung++;

                throw new RuntimeException('exceeded the timeout');
            },
            '*' => Process::result(exitCode: 3),
        ]);

        $this->artisan('garmin:look')->assertSuccessful();
        $this->artisan('garmin:look')->assertSuccessful();

        // Each was tried once and is now left alone for a while.
        $this->assertSame(1, $hung);
        $this->assertRuns(1);
    }

    public function test_a_run_that_ends_well_ends_the_pause(): void
    {
        Process::fake(['*' => Process::sequence()
            ->push(Process::result(exitCode: FetchGarminCommand::RATE_LIMITED))
            ->whenEmpty(Process::result())]);

        $this->artisan('garmin:look')->assertSuccessful();
        $this->assertRuns(1);

        $this->artisan('garmin:fetch', ['--tenant' => $this->owner->id])->assertSuccessful();
        $this->artisan('garmin:look')->assertSuccessful();
        $this->assertRuns(4);
    }
}
