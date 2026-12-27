<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\PushSend;
use App\Models\PushSubscription;
use App\Models\User;
use App\Push\Vapid;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\SeedsSessions;
use Tests\TestCase;

/**
 * Word of a session, sent at the end of the fetch that brought it: once,
 * to its own athlete, and not at all where there is nothing to say.
 */
class SessionNoticeTest extends TestCase
{
    use RefreshDatabase;
    use SeedsSessions;

    private static array $keys;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$keys = Vapid::generate();
    }

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'push.vapid.public_key' => self::$keys['public'],
            'push.vapid.private_key' => self::$keys['private'],
            'push.vapid.subject' => 'mailto:athlete@example.com',
        ]);
        Process::fake();
        PushSubscription::remember('https://fcm.googleapis.com/fcm/send/device-1', 'iPhone', $this->athlete());
    }

    private function feedOf(User $user): TestResponse
    {
        return $this->actingAs($user)->getJson('/push/next')->assertOk();
    }

    public function test_a_session_rings_once_however_often_garmin_is_asked(): void
    {
        Http::fake();
        $this->seedSession(1);

        $this->artisan('garmin:fetch')->assertSuccessful();
        $this->artisan('garmin:fetch')->assertSuccessful();

        Http::assertSentCount(1);
        $sent = PushSend::sole();
        $this->assertSame([1, 1], [$sent->activity_id, $sent->devices]);
    }

    public function test_a_walk_and_an_old_session_are_no_news(): void
    {
        Http::fake();
        $this->seedSession(1, type: 'walking');
        $this->seedSession(2, hoursAgo: 20);

        $this->artisan('garmin:fetch')->assertSuccessful();

        Http::assertNothingSent();
        $this->assertSame(0, PushSend::count());
    }

    public function test_two_sessions_that_arrive_together_share_one_ring(): void
    {
        Http::fake();
        $this->seedSession(1, hoursAgo: 5);
        $this->seedSession(2);

        $this->artisan('garmin:fetch')->assertSuccessful();

        Http::assertSentCount(1);
        $this->feedOf($this->athlete())->assertJsonPath('window.title', 'Strength 60 min + Strength 60 min');
    }

    /** The push service of one phone being down is neither news for the other nor silence. */
    public function test_a_phone_that_cannot_be_reached_costs_the_other_neither_its_ring_nor_its_rest(): void
    {
        PushSubscription::remember('https://updates.push.services.mozilla.com/device-2', 'Firefox', $this->athlete());
        $this->seedSession(1);

        foreach (['fcm.googleapis.com', 'updates.push.services.mozilla.com'] as $down) {
            PushSend::query()->delete();
            $rings = 0;
            Http::swap(new HttpFactory);
            Http::fake(function (Request $request) use ($down, &$rings) {
                if (str_contains($request->url(), $down)) {
                    throw new ConnectionException('Could not resolve '.$request->url());
                }

                $rings++;

                return Http::response(status: 201);
            });

            $this->artisan('garmin:fetch')->assertSuccessful();
            $this->artisan('garmin:fetch')->assertSuccessful();

            $this->assertSame(1, $rings, "with {$down} down");
        }
    }

    public function test_a_session_no_phone_was_told_about_stays_due(): void
    {
        Http::fakeSequence()->pushStatus(500)->pushStatus(201);
        $this->seedSession(1);

        $this->artisan('garmin:fetch')->assertSuccessful();
        $this->assertSame(0, PushSend::count());

        $this->artisan('garmin:fetch')->assertSuccessful();
        $this->assertSame(1, PushSend::count());
    }

    /** The phone asks the feed within moments, and another run may be ringing for the same session. */
    public function test_a_ring_is_booked_before_it_goes_out_and_takes_back_only_its_own_booking(): void
    {
        $athlete = $this->athlete();
        $ring = fn (int $devices): Closure => function () use ($athlete, $devices): int {
            $this->assertNotEmpty(PushSend::latestSessions($athlete, now()->subMinute()));

            return $devices;
        };

        PushSend::once(PushSend::KIND_SESSION, $athlete, $ring(1), [1]);
        PushSend::once(PushSend::KIND_SESSION, $athlete, $ring(0), [1, 2]);

        $this->assertSame([1], PushSend::pluck('activity_id')->all());
    }

    public function test_the_notification_names_what_it_loaded_to_its_own_athlete_only(): void
    {
        Http::fake();
        $this->seedSession(1);
        $this->artisan('garmin:fetch')->assertSuccessful();

        $this->feedOf(User::factory()->create())->assertJsonPath('window', null);

        $told = $this->feedOf($this->athlete())
            ->assertJsonPath('window.type', 'session')
            ->assertJsonPath('window.url', route('dashboard', ['session' => 1]).'#koerperkarte');
        $this->assertMatchesRegularExpression('/^Ready again: Quads \w+ \d+:00/', $told->json('window.body'));
    }
}
