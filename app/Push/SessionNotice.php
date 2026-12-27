<?php

declare(strict_types=1);

namespace App\Push;

use App\Garmin\GarminData;
use App\Garmin\MuscleFreshness;
use App\Garmin\MuscleTimeline;
use App\Garmin\SessionOutlook;
use App\Models\PushSend;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Word on a session once the watch has synced it: what it loaded, the hour
 * each of those muscles is ready again, and what they leave room for now.
 *
 * Composed twice like every push, before the phone rings and again as the
 * notification is shown, so its hours are those of the moment it is read.
 */
class SessionNotice
{
    /**
     * A session that ended longer ago is no news. Wide enough for a watch
     * that syncs in the evening, and for one that keeps the time of another
     * continent while this app keeps its own.
     */
    private const NEWS_HOURS = 12;

    /** Muscles named with their hour: a lock screen has room for three. */
    private const NAMED = 3;

    public function __construct(
        private GarminData $garmin,
        private MuscleFreshness $muscleFreshness,
        private WebPush $push,
    ) {}

    /**
     * Rings once for whatever the athlete has not been told about yet, and
     * returns how many of their devices took it.
     */
    public function announce(User $athlete): int
    {
        $devices = $athlete->pushSubscriptions()->get();
        $due = $devices->isEmpty() ? [] : $this->due($athlete);

        if ($due === [] || $this->compose($due) === null) {
            return 0;
        }

        return PushSend::once(PushSend::KIND_SESSION, $athlete,
            fn (): int => $this->push->wakeAll($devices, 'session'), $due);
    }

    /**
     * The activities the athlete has not been told about yet.
     *
     * @return list<int>
     */
    private function due(User $athlete): array
    {
        $since = now()->subHours(self::NEWS_HOURS);

        return $this->garmin->activities(1)
            ->filter(fn (object $activity): bool => Carbon::parse($activity->start_local)
                ->addSeconds((int) $activity->duration_s)->gte($since))
            ->map(fn (object $activity): int => (int) $activity->id)
            ->diff(PushSend::query()->for($athlete)->whereNotNull('activity_id')->pluck('activity_id'))
            ->values()
            ->all();
    }

    /**
     * The notification, or null when none of these activities loaded a
     * muscle: a walk has nothing to report.
     *
     * @param  list<int>  $activityIds
     * @return array{title: string, body: string, url: string}|null
     */
    public function compose(array $activityIds): ?array
    {
        $freshness = $this->muscleFreshness->today($this->garmin);
        $timeline = $freshness['timeline'];
        $sessions = $timeline === null ? [] : MuscleTimeline::sessionsOf($timeline, $activityIds);

        if ($sessions === []) {
            return null;
        }

        return [
            'title' => collect($sessions)->unique('id')->map($this->name(...))->implode(' + '),
            'body' => implode("\n", array_filter([
                $this->held(MuscleTimeline::loadOf($sessions), $timeline),
                $this->room($freshness['zones'], $timeline),
            ])),
            'url' => route('dashboard', ['session' => end($sessions)['id']]).'#koerperkarte',
        ];
    }

    /** "Kraft 52 min", as the time axis names it. */
    private function name(array $session): string
    {
        return $session['minutes'] === null
            ? $session['label']
            : $session['label'].' '.__(':minutes min', ['minutes' => $session['minutes']]);
    }

    /**
     * The muscles it holds back, the hardest hit first.
     *
     * @param  array<string, float>  $load
     */
    private function held(array $load, array $timeline): string
    {
        $freeAt = collect($load)
            ->map(fn (float $points, string $zone): ?int => MuscleTimeline::freeAt(
                $timeline, $zone, MuscleFreshness::FREE_FROM, $timeline['now'],
            ))
            ->filter(fn (?int $at): bool => $at > $timeline['now']);

        if ($freeAt->isEmpty()) {
            return __('Everything it loaded is still ready');
        }

        $labels = MuscleFreshness::zoneLabels();
        $zones = $freeAt->take(self::NAMED)
            ->map(fn (int $at, string $zone): string => $labels[$zone].' '.MuscleTimeline::clock($timeline, $at))
            ->implode(', ');

        return $freeAt->count() > self::NAMED
            ? __('Ready again: :zones and :count more', ['zones' => $zones, 'count' => $freeAt->count() - self::NAMED])
            : __('Ready again: :zones', ['zones' => $zones]);
    }

    /** What the muscles leave room for, as the card beside the figure answers it. */
    private function room(array $zones, array $timeline): ?string
    {
        $labels = SessionOutlook::labels();
        $known = collect(SessionOutlook::now($zones, $timeline))->whereNotNull('freeAt');
        $ready = $known->where('freeAt', '<=', $timeline['now']);

        return match (true) {
            $known->isEmpty() => null,
            $ready->isEmpty() => __('Next: :session from :moment', [
                'session' => $labels[$known->first()['key']],
                'moment' => MuscleTimeline::clock($timeline, $known->first()['freeAt']),
            ]),
            $ready->count() === count($labels) => __('Ready now for any session'),
            default => __('Ready now: :sessions', [
                'sessions' => $ready->map(fn (array $kind): string => $labels[$kind['key']])->implode(', '),
            ]),
        };
    }
}
