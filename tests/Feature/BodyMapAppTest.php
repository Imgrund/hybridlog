<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Garmin\GarminData;
use App\Garmin\MuscleFreshness;
use App\Models\ConnectorSettings;
use App\Models\SymptomLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * The body map inside a chat. The page it is drawn on is one for everybody
 * and comes from this installation; what it shows travels beside the answer
 * of the tool. Everything here breaks without a word: the chat leaves the
 * place empty, or it is told what the athlete meant to keep.
 */
class BodyMapAppTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $date = date('Y-m-d', strtotime('-1 day'));
        $this->seedMirror('activities', [[
            'id' => 1, 'date' => $date, 'start_local' => $date.'T18:00:00.0',
            'type_key' => 'strength_training', 'duration_s' => 3600.0, 'training_load' => 120.0,
        ]]);
        $this->seedMirror('strength_sets', array_map(fn (int $i): array => [
            'activity_id' => 1, 'set_index' => $i, 'exercise_category' => 'SQUAT', 'set_type' => 'ACTIVE',
            'reps' => 5, 'weight_g' => 80_000.0, 'start_local' => $date.'T18:0'.$i.':00.0',
        ], range(1, 6)));
        SymptomLog::create([
            'user_id' => $this->athlete()->id, 'date' => date('Y-m-d'), 'logged_at' => now(),
            'symptom' => 'stiff thigh', 'body_zone' => 'QUADRICEPS', 'severity' => 2,
        ]);
    }

    /** What the server answers, the way a chat asks for it. */
    private function rpc(string $method, array $params = [], ?User $as = null): array
    {
        Passport::actingAs($as ?? $this->athlete(), ['mcp:use'], 'api');

        return $this->postJson('/mcp/garmin', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params])
            ->assertOk()->json('result');
    }

    private function ask(array $arguments = []): array
    {
        return $this->rpc('tools/call', ['name' => 'get-muscle-map-tool', 'arguments' => (object) $arguments]);
    }

    private function page(?User $as = null): array
    {
        $tool = array_column($this->rpc('tools/list', as: $as)['tools'], null, 'name')['get-muscle-map-tool'];

        return $this->rpc('resources/read', ['uri' => $tool['_meta']['ui']['resourceUri']], $as)['contents'][0];
    }

    public function test_the_tool_names_a_page_that_may_load_what_it_needs(): void
    {
        $page = $this->page();
        $may = $page['_meta']['ui']['csp'];
        preg_match_all('~(?:src|href)="(https?://[^/"]+)[^"]*/chat\.(?:js|css)"~', $page['text'], $loaded);

        $this->assertSame('text/html;profile=mcp-app', $page['mimeType']);
        $this->assertCount(2, $loaded[1]);
        foreach ($loaded[1] as $address) {
            $this->assertContains($address, $may['resourceDomains']);
            // The body itself is fetched, not linked.
            $this->assertContains($address, $may['connectDomains']);
        }
    }

    public function test_the_image_lets_the_chat_read_what_the_page_loads(): void
    {
        // The page stands on an address of the chat's own, and a browser
        // hands it a file from another one only with this header.
        $server = file_get_contents(base_path('docker/Caddyfile'));
        $this->assertSame(1, preg_match('~^\s*header @shared Access-Control-Allow-Origin "\*"$~m', $server));
        $this->assertSame(1, preg_match('~^\s*@shared path (.+)$~m', $server, $shared));

        $this->assertEqualsCanonicalizing(
            ['/build/assets/*', '/build/chat.js', '/build/chat.css'],
            explode(' ', $shared[1]),
        );
    }

    public function test_an_empty_mirror_is_told_apart_from_an_answer_that_lost_its_map(): void
    {
        // The page asks once more where the name is missing, and leaves where nothing stands under it.
        $answer = $this->rpc('tools/call', ['name' => 'get-muscle-map-tool'], User::factory()->create());

        $this->assertSame(['hybridlog/body-map' => null], $answer['_meta']);
    }

    public function test_the_page_is_the_same_whoever_asks(): void
    {
        // A chat may keep it and use it again in the next conversation.
        $this->assertSame($this->page(User::factory()->create())['text'], $this->page()['text']);
    }

    public function test_the_page_is_given_exactly_the_words_it_reads(): void
    {
        $sources = file_get_contents(resource_path('views/mcp/body-map.blade.php')).file_get_contents(resource_path('js/chat.js'));
        preg_match_all('/\bwords\.(\w+)/', $sources, $read);

        $this->assertEqualsCanonicalizing(
            array_values(array_unique($read[1])),
            array_keys($this->ask()['_meta']['hybridlog/body-map']['words']),
        );
    }

    public function test_the_chat_draws_the_body_the_dashboard_draws(): void
    {
        // One reading for both: two of them would lie a second apart.
        $model = app(MuscleFreshness::class)->today(app(GarminData::class));
        $this->partialMock(MuscleFreshness::class, fn (MockInterface $mock) => $mock->shouldReceive('compute')->andReturn($model));

        $html = $this->actingAs($this->athlete())->get('/')->getContent();
        $this->assertSame(1, preg_match("/bodyMap\(JSON\.parse\('(.*?)'\)\)/", $html, $state));
        $dashboard = json_decode((string) json_decode('"'.$state[1].'"'), true);
        $chat = $this->ask()['_meta']['hybridlog/body-map']['map'];

        $this->assertSame('stiff thigh', $chat['zones']['QUADRICEPS']['symptom']['symptom']);
        $this->assertEquals($dashboard['zones'], $chat['zones']);
        $this->assertEquals($dashboard['timeline'], $chat['timeline']);
        $this->assertEquals($dashboard['scale'], $chat['scale']);
    }

    public function test_what_the_athlete_withholds_does_not_travel_beside_the_answer(): void
    {
        $settings = ConnectorSettings::for($this->athlete());

        $settings->update(['allow_symptoms' => false]);
        $answer = $this->ask();
        $this->assertArrayHasKey('hybridlog/body-map', $answer['_meta']);
        $this->assertStringNotContainsString('stiff thigh', json_encode($answer));

        $settings->update(['share_health_data' => false]);
        $this->assertArrayNotHasKey('_meta', $this->ask());
    }

    public function test_the_answer_and_the_figure_name_a_zone_in_the_language_of_the_chat(): void
    {
        $answer = $this->ask(['locale' => 'de']);

        $this->assertSame('Quadrizeps', json_decode($answer['content'][0]['text'], true)['zones']['QUADRICEPS']['label']);
        $this->assertSame('Quadrizeps', $answer['_meta']['hybridlog/body-map']['map']['zones']['QUADRICEPS']['label']);
    }
}
