<?php

namespace App\Garmin;

use Illuminate\Support\Carbon;

/**
 * The freshness model as a function of time instead of as one reading.
 *
 * MuscleFreshness answers for this moment. What it takes to answer for any
 * other one is small: the sessions that put the load there, the shared
 * ceiling and the half-lives. That is what travels to the page, so moving
 * along the axis costs no request, and yesterday's body or Thursday's can
 * be drawn from the same numbers as today's.
 *
 * loadAt() and freeAt() evaluate it for what the page paints before it has
 * a script; the browser goes on from there in resources/js/muscle-model.js
 * and has to arrive at the same numbers. Two implementations of one formula
 * drift silently, so MuscleTimelineTest runs both and compares.
 */
final class MuscleTimeline
{
    /** Whole days shown before today: two training weeks to read a rhythm in. */
    public const PAST_DAYS = 14;

    /** Whole days shown after today. Further out the next session decides, not the decay. */
    public const AHEAD_DAYS = 3;

    /**
     * How far back sessions travel along. The axis itself needs its own
     * length plus the memory of the model; the longest window counted in
     * sets reaches two days further.
     */
    private const SESSION_DAYS = 28;

    /**
     * @param  array<string, array<string, array{points: float, sessions: array<string, array<string, mixed>>}>>  $dayZone
     * @return array{from: int, now: int, to: int, tz: string, days: list<int>, ceiling: float, halfLife: array<string, float>, leadHours: int, memoryHours: int, sessions: list<array{id: string, at: int, anchor: int, label: string, kind: string, family: string, minutes: int|null, load: int|null, measured: bool, moves: array<string, int>, zones: array<string, float>, sets: array<string, float>}>}
     */
    public static function from(array $dayZone, float $ceiling, int $now): array
    {
        $today = date('Y-m-d', $now);
        $midnight = fn (int $offset): int => (int) strtotime(sprintf('%s 00:00 %+d days', $today, $offset));

        $from = $midnight(-self::PAST_DAYS);

        return [
            'from' => $from,
            'now' => $now,
            'to' => $midnight(self::AHEAD_DAYS + 1),
            'tz' => date_default_timezone_get(),
            // Resolved here rather than counted up in 24-hour steps by the
            // browser: two days a year are not 24 hours long.
            'days' => array_map($midnight, range(-self::PAST_DAYS, self::AHEAD_DAYS)),
            'ceiling' => round($ceiling, 3),
            'halfLife' => array_map(MuscleFreshness::halfLife(...), array_combine(
                config('muscle_map.zones'),
                config('muscle_map.zones'),
            )),
            'leadHours' => MuscleFreshness::LEAD_HOURS,
            'memoryHours' => MuscleFreshness::MEMORY_HOURS,
            'sessions' => self::sessions($dayZone, min(
                $from - MuscleFreshness::MEMORY_HOURS * 3600,
                $midnight(-self::SESSION_DAYS),
            )),
        ];
    }

    /** Load left in a zone at `t`, 0 to 100, knowing only what had been trained by then. */
    public static function loadAt(array $timeline, string $zone, int $t): float
    {
        return $timeline['ceiling'] > 0
            ? 100 * min(1.0, self::accumulated($timeline, $zone, $t) / $timeline['ceiling'])
            : 0.0;
    }

    /**
     * The first moment from `t` on at which a zone is back at `freshness`,
     * if nothing else is trained. `t` itself when it already is, null when
     * there is no such moment.
     *
     * Past the last session every term of the sum shares one half-life, so
     * the whole accumulation decays as a single exponential and the moment
     * inverts in closed form rather than by stepping through hours. Read at
     * that session's anchor, not at `t`: until then the older ones go on
     * decaying, and skipping those hours put the forecast late by as many.
     */
    public static function freeAt(array $timeline, string $zone, float $freshness, int $t): ?int
    {
        $target = $timeline['ceiling'] * (1 - $freshness / 100);
        if (self::accumulated($timeline, $zone, $t) <= $target) {
            return $t;
        }
        if ($target <= 0) {
            return null;
        }

        $anchor = $t;
        foreach (self::knownSessions($timeline, $t) as $session) {
            if (isset($session['zones'][$zone])) {
                $anchor = max($anchor, $session['anchor']);
            }
        }
        $left = self::accumulated($timeline, $zone, $anchor);

        return $left <= $target
            ? $anchor
            : $anchor + (int) round($timeline['halfLife'][$zone] * 3600 * log($left / $target, 2));
    }

    /**
     * The sessions behind these activities, oldest first: none for one that
     * loads no muscle, two for one that ran past midnight.
     *
     * @param  list<int>  $activityIds
     * @return list<array<string, mixed>>
     */
    public static function sessionsOf(array $timeline, array $activityIds): array
    {
        return array_values(array_filter(
            $timeline['sessions'],
            fn (array $session): bool => in_array((int) $session['id'], $activityIds, true),
        ));
    }

    /**
     * What sessions put on each zone between them, strongest first.
     *
     * @param  list<array{zones: array<string, float>}>  $sessions
     * @return array<string, float>
     */
    public static function loadOf(array $sessions): array
    {
        $load = [];
        foreach ($sessions as $session) {
            foreach ($session['zones'] as $zone => $points) {
                $load[$zone] = ($load[$zone] ?? 0.0) + $points;
            }
        }
        arsort($load);

        return $load;
    }

    /**
     * The hour a forecast is named by. Rounded up: the model does not know
     * minutes, and the zone has to be free at the hour named.
     */
    public static function hour(array $timeline, int $freeAt): Carbon
    {
        return Carbon::createFromTimestamp($freeAt, $timeline['tz'])->ceilHour();
    }

    /**
     * The same in the words the page uses for it: "Mo 23 Uhr". Said the same
     * way by clock() in resources/js/body-insights.js.
     */
    public static function clock(array $timeline, int $freeAt): string
    {
        $at = self::hour($timeline, $freeAt);

        return __(':day :hour:00', ['day' => $at->isoFormat('dd'), 'hour' => $at->hour]);
    }

    private static function accumulated(array $timeline, string $zone, int $t): float
    {
        $sum = 0.0;
        foreach (self::knownSessions($timeline, $t) as $session) {
            $points = $session['zones'][$zone] ?? 0.0;
            $hours = ($t - $session['anchor']) / 3600;
            if ($points > 0 && $hours >= -$timeline['leadHours'] && $hours <= $timeline['memoryHours']) {
                $sum += $points * 0.5 ** (max(0.0, $hours) / $timeline['halfLife'][$zone]);
            }
        }

        return $sum;
    }

    /**
     * The sessions a reading at `t` knows about. From now on that is all of
     * them: a watch set to another time zone can stamp a session minutes
     * into the server's future, and it still counts.
     */
    private static function knownSessions(array $timeline, int $t): array
    {
        return $t >= $timeline['now']
            ? $timeline['sessions']
            : array_filter($timeline['sessions'], fn (array $session): bool => $session['at'] <= $t);
    }

    /**
     * The day buckets turned around: per session what it did to each zone,
     * oldest first. Sessions older than anything counted on the page stay
     * home.
     *
     * @param  array<string, array<string, array{sessions: array<string, array<string, mixed>>}>>  $dayZone
     * @return list<array<string, mixed>>
     */
    private static function sessions(array $dayZone, int $since): array
    {
        $sessions = [];
        foreach ($dayZone as $zone => $days) {
            foreach ($days as $day => $entry) {
                $anchor = MuscleFreshness::anchor($day);
                if ($anchor < $since) {
                    continue;
                }
                foreach ($entry['sessions'] as $id => $session) {
                    // Keyed by day as well: a session past midnight sits in
                    // two buckets that decay from two different anchors.
                    $key = $day.'|'.$id;
                    $sessions[$key] ??= [
                        'id' => (string) $id,
                        'at' => $session['at'],
                        'anchor' => $anchor,
                        'label' => $session['label'],
                        'kind' => $session['kind'],
                        'family' => $session['family'],
                        'minutes' => $session['minutes'],
                        'load' => $session['load'],
                        'measured' => $session['measured'],
                        'moves' => $session['moves'],
                        'zones' => [],
                        'sets' => [],
                    ];
                    $sessions[$key]['at'] = min($sessions[$key]['at'], $session['at']);
                    $sessions[$key]['zones'][$zone] = round($session['points'], 2);
                    if ($session['sets'] > 0) {
                        $sessions[$key]['sets'][$zone] = round($session['sets'], 2);
                    }
                }
            }
        }
        usort($sessions, fn (array $a, array $b): int => $a['at'] <=> $b['at']);

        return $sessions;
    }
}
