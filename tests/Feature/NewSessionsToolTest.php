<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Mcp\Servers\GarminHealthServer;
use App\Mcp\Tools\GetMuscleMapTool;
use App\Mcp\Tools\GetNewSessionsTool;
use App\Models\ConnectorSettings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Tests\Concerns\SeedsSessions;
use Tests\TestCase;

/** What a chat, or a check on a schedule, is told about sessions it has not seen yet. */
class NewSessionsToolTest extends TestCase
{
    use RefreshDatabase;
    use SeedsSessions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->athlete();
    }

    /** @return array<string, mixed> */
    private function answer(string $tool, array $arguments = []): array
    {
        $answer = $this->app->call([new $tool, 'execute'], ['request' => new Request($arguments)]);
        $response = $answer instanceof ResponseFactory ? $answer->responses()->sole() : $answer;

        return json_decode((string) $response->content(), true);
    }

    public function test_it_returns_what_arrived_since_the_last_look_and_nothing_else(): void
    {
        $this->seedSession(1, hoursAgo: 60);
        $this->seedSession(2, hoursAgo: 3);
        $this->seedSession(3, type: 'walking', for: User::factory()->create());

        $first = $this->answer(GetNewSessionsTool::class);
        $this->assertSame([2], array_column($first['sessions'], 'id'));
        $this->assertSame(2, $first['newest_id']);

        $this->assertSame([], $this->answer(GetNewSessionsTool::class, ['after_id' => $first['newest_id']])['sessions']);
        // Garmin's ids decide, not the clock: a watch that syncs days late still brings news.
        $this->assertSame([1, 2], array_column($this->answer(GetNewSessionsTool::class, ['after_id' => 0])['sessions'], 'id'));
    }

    public function test_it_names_the_muscles_and_hours_the_muscle_map_names(): void
    {
        $this->seedSession(1);

        $muscles = $this->answer(GetNewSessionsTool::class, ['locale' => 'de'])['sessions'][0]['muscles'];
        $map = $this->answer(GetMuscleMapTool::class, ['locale' => 'de'])['zones'];

        $this->assertSame('Quadrizeps', $muscles[0]['label']);
        foreach ($muscles as $muscle) {
            $this->assertSame($map[$muscle['zone']]['label'], $muscle['label']);
            $this->assertSame($map[$muscle['zone']]['freshness'], $muscle['freshness']);
            $this->assertSame($map[$muscle['zone']]['recovers_at'] ?? null, $muscle['recovers_at'] ?? null);
        }
    }

    public function test_it_obeys_the_switch_for_health_data(): void
    {
        ConnectorSettings::for($this->athlete())->update(['share_health_data' => false]);

        GarminHealthServer::tool(GetNewSessionsTool::class, [])->assertHasErrors();
    }
}
