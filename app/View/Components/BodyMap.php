<?php

namespace App\View\Components;

use App\Garmin\MuscleBalance;
use App\Garmin\MuscleFreshness;
use App\Garmin\MuscleHighlights;
use App\Garmin\MuscleTimeline;
use App\Garmin\SessionOutlook;
use App\View\Heartbeat;
use Illuminate\Support\Carbon;
use Illuminate\View\Component;
use Illuminate\View\View;

/**
 * Schematic body map: anterior + posterior silhouettes with muscle zones
 * colored by load (inverse freshness) and four body-system markers.
 *
 * Polygon data: MIT-licensed muscle polygons from the body-highlighter
 * project family (https://github.com/lahaxearnaud/body-highlighter),
 * converted to JSON in resources/data/body-polygons.json.
 */
class BodyMap extends Component
{
    /** Ramp steps live as CSS custom properties (--load-0..9) so light
     *  and dark mode carry their own scale; see resources/css/app.css. */
    private const RAMP_STEPS = 10;

    /** How hard the ramp bends toward the low end; see rampCurve(). */
    private const RAMP_GAMMA = 0.55;

    /** Below this load a zone reads as recovered and stays off the ramp. */
    private const NEUTRAL_BELOW = 5;

    /**
     * Where each reading begins, in % freshness, freshest first. The words
     * for them are bandLabels(); the browser gets both, because off the
     * time axis it has to name a reading the server never computed.
     */
    private const BANDS = ['fresh' => MuscleFreshness::FRESH_FROM, 'loaded' => 45, 'worked' => 20, 'spent' => 0];

    /** Below this freshness a zone earns the second channel on the map. */
    private const SPENT_BELOW = self::BANDS['worked'];

    /**
     * Right end of the bullets that hold weekly sets against the corridor:
     * its upper end sits at five sixths, so a week beyond it still shows.
     */
    public const SETS_SCALE = 24;

    /** Distance between the silhouette box and its caption pills. */
    private const PILL_GAP = 5;

    /** Air beyond the widest pill, so a wide glyph never touches the edge. */
    private const PILL_CLEARANCE = 2;

    public array $sides;

    /** Panel payload per zone: label, freshness fields and what was reported. */
    public array $zones;

    /** Zone keys with load history, strongest load first. */
    public array $ranked;

    /** Zone keys Garmin never reported load for; never part of the ranking. */
    public array $unknown;

    /**
     * Zone keys as Garmin spells them, with the words the panel shows.
     * Filled in the constructor from the domain's one label source, so
     * map, teaser and deficit hints cannot name the same zone apart.
     */
    public array $zoneLabels;

    /**
     * The five body-system markers on the anterior silhouette. `fx`/`fy`
     * are fractions of the figure box, `capdy` lifts the caption off the
     * marker so no two leader lines cross. Kept here rather than in the
     * template because the caption widths decide how much room the
     * viewBox has to reserve beside the figure.
     */
    public array $findings;

    public array $statusLabels;

    /** The lens control: freshness now, or accumulated volume per window. */
    public array $lenses;

    /** Weekly set corridor the zone detail reports against. */
    public array $corridor;

    /** Per kind of session what limits it now and until when; empty without history. */
    public array $outlook = [];

    /** What stands out across the zones; see MuscleHighlights. */
    public array $highlights = [];

    /** The last four weeks as opposing halves, or null while too few sets are on record. */
    public ?array $balance = null;

    /** Every zone at the end of every day on the axis; empty without history. */
    public array $ledger = [];

    /** The sessions of each of those days, each on the day it began. */
    public array $sessionDays = [];

    private array $zoneAlias = [
        'LEFT_SOLEUS' => 'CALVES',
        'RIGHT_SOLEUS' => 'CALVES',
        'ABDUCTOR' => 'ABDUCTORS',
    ];

    public function __construct(
        public array $freshness = [],
        public array $systems = [],
        public array $volumeCeiling = [],
        public array $symptoms = [],
        /** Pulse and its swing for the heart inside the solid; see
         *  Heartbeat. Null keeps that heart still, which is the honest
         *  answer when nothing was measured. */
        public ?Heartbeat $beat = null,
        /** The same model as a function of time, see MuscleTimeline. Null
         *  while no zone has history: there is no axis to move along. */
        public ?array $timeline = null,
    ) {
        $this->zoneLabels = MuscleFreshness::zoneLabels();

        $this->findings = [
            'heart' => ['name' => __('Heart'), 'fx' => 0.565, 'fy' => 0.240, 'side' => 'right', 'capdy' => -14],
            'head' => ['name' => __('Sleep'), 'fx' => 0.500, 'fy' => 0.030, 'side' => 'right', 'capdy' => 2],
            'lungs' => ['name' => __('Breathing'), 'fx' => 0.415, 'fy' => 0.215, 'side' => 'left', 'capdy' => -12],
            'core' => ['name' => __('Autonomic'), 'fx' => 0.500, 'fy' => 0.395, 'side' => 'left', 'capdy' => 10],
            'metabolism' => ['name' => __('Metabolism'), 'fx' => 0.535, 'fy' => 0.470, 'side' => 'right', 'capdy' => 12],
        ];

        $this->statusLabels = [
            'good' => __('OK'),
            'warning' => __('Watch'),
            'serious' => __('Caution'),
            'critical' => __('Critical'),
            'none' => __('no data'),
        ];
        // Nothing measured is no finding, and an OK would claim one. Where only
        // the headline measure is missing, the first one there stands in for it.
        $this->systems = array_map(function (array $system): array {
            $fact = $system['facts'][0] ?? null;

            return match (true) {
                $system['value'] !== '–' => $system,
                $fact === null => [...$system, 'status' => 'none', 'value' => __('no data')],
                default => [...$system, 'value' => $fact['label'].' '.$fact['value']],
            };
        }, $systems);

        $raw = json_decode(file_get_contents(resource_path('data/body-polygons.json')), true);

        $this->sides = [];
        foreach (['anterior', 'posterior'] as $side) {
            $entries = [];
            $minX = $minY = INF;
            $maxX = $maxY = -INF;
            foreach ($raw[$side] as $entry) {
                foreach ($entry['polygons'] as $poly) {
                    foreach (preg_split('/\s+/', trim($poly)) as $i => $coord) {
                        $v = (float) $coord;
                        if ($i % 2 === 0) {
                            $minX = min($minX, $v);
                            $maxX = max($maxX, $v);
                        } else {
                            $minY = min($minY, $v);
                            $maxY = max($maxY, $v);
                        }
                    }
                }
                // Aliased duplicates (left/right soleus) merge into their
                // zone so every zone is exactly one control per silhouette:
                // one tab stop, one hover surface, one selection contour.
                $zone = $this->zoneAlias[$entry['muscle']] ?? $entry['muscle'];
                if (isset($entries[$zone])) {
                    $entries[$zone]['polygons'] = array_merge($entries[$zone]['polygons'], $entry['polygons']);
                } else {
                    $entries[$zone] = ['zone' => $zone, 'polygons' => $entry['polygons']];
                }
            }
            $pad = 4;
            $this->sides[$side] = [
                'entries' => array_values($entries),
                'figure' => [
                    'x' => $minX - $pad,
                    'y' => $minY - $pad,
                    'w' => $maxX - $minX + 2 * $pad,
                    'h' => $maxY - $minY + 2 * $pad,
                ],
            ];
        }

        // Both silhouettes are drawn from one unit height and one unit
        // figure width, so they stay the same size as each other. Only the
        // anterior reserves room for its caption pills: the posterior has
        // none and would otherwise pay for a margin it never uses, which
        // is what the whole map is scaled down by. The template sizes the
        // two columns by `unitWidth`, which is what keeps the one scale
        // across both boxes.
        $maxH = max(array_map(fn ($s) => $s['figure']['h'], $this->sides));
        $figW = max(array_map(fn ($s) => $s['figure']['w'], $this->sides));
        foreach ($this->sides as $side => $data) {
            $f = $data['figure'];
            $unitW = $figW + ($side === 'anterior' ? 2 * $this->pillMargin() : 0);
            $extraY = ($maxH - $f['h']) / 2;
            $extraX = ($unitW - $f['w']) / 2;
            $this->sides[$side]['unitWidth'] = round($unitW, 1);
            $this->sides[$side]['viewBox'] = sprintf(
                '%s %s %s %s',
                round($f['x'] - $extraX, 1),
                round($f['y'] - $extraY, 1),
                round($unitW, 1),
                round($maxH, 1),
            );
            // The same box without the caption margin, for the thumbnail in
            // the sheet header: it draws no pills, and reserving room for
            // them there would shrink the silhouette to pay for empty air.
            $this->sides[$side]['figureBox'] = sprintf(
                '%s %s %s %s',
                round($f['x'] - ($figW - $f['w']) / 2, 1),
                round($f['y'] - $extraY, 1),
                round($figW, 1),
                round($maxH, 1),
            );
        }

        $this->corridor = config('muscle_map.weekly_set_corridor');
        $this->zones = $this->buildZones();
        [$this->ranked, $this->unknown] = $this->splitZones();
        $this->lenses = $this->buildLenses();
        if ($this->timeline !== null) {
            $this->outlook = SessionOutlook::now($this->zones, $this->timeline);
            $this->highlights = MuscleHighlights::from($this->zones, $this->timeline, $this->corridor);
            $this->balance = MuscleBalance::from($this->timeline);
            $this->ledger = array_map($this->buildTrace(...), array_combine($this->ranked, $this->ranked));
            $this->sessionDays = $this->buildSessionDays();
        }
    }

    /**
     * Centre of a zone's polygons, where its symptom marker sits. The
     * average of the points rather than the bounding-box middle: a
     * C-shaped zone (the obliques wrap the trunk) has its box centre
     * outside the muscle, and the marker would float beside the body.
     *
     * @param  list<string>  $polygons
     * @return array{x: float, y: float}
     */
    public static function polygonCentre(array $polygons): array
    {
        $sumX = $sumY = 0.0;
        $n = 0;
        foreach ($polygons as $poly) {
            $coords = preg_split('/\s+/', trim($poly));
            for ($i = 0; $i + 1 < count($coords); $i += 2) {
                $sumX += (float) $coords[$i];
                $sumY += (float) $coords[$i + 1];
                $n++;
            }
        }

        return $n > 0
            ? ['x' => round($sumX / $n, 1), 'y' => round($sumY / $n, 1)]
            : ['x' => 0.0, 'y' => 0.0];
    }

    /**
     * The lens control over the map. Freshness answers "what can I train
     * tonight", the volume windows answer "where has my training gone",
     * and they are genuinely different readings: freshness decays, volume
     * does not. Naming the window on screen is what makes the colour
     * depth readable at all.
     *
     * @return list<array{key: string, name: string, desc: string}>
     */
    private function buildLenses(): array
    {
        $lenses = [[
            'key' => 'freshness',
            'name' => __('Freshness'),
            'desc' => __('What is left in the tank right now, decayed per zone.'),
        ]];
        foreach (MuscleFreshness::WINDOWS as $span) {
            $lenses[] = [
                'key' => (string) $span,
                'name' => __(':days days', ['days' => $span]),
                'desc' => __('Accumulated load of the last :days days, against your loudest zone in that window.', ['days' => $span]),
            ];
        }

        return $lenses;
    }

    /**
     * One zone along the axis: what is left in it at the end of each day and
     * which sessions put it there. Today reads now rather than its end, so
     * the column under the cursor and the figure beside it agree on load.
     *
     * The mark needs a session that would colour the zone on its own; a set
     * of chops is no shoulder day.
     *
     * @return list<array{at: int, load: float, fill: string, height: float, sessions: list<string>}>
     */
    private function buildTrace(string $zone): array
    {
        $visible = self::NEUTRAL_BELOW / 100 * $this->timeline['ceiling'];
        $stimuli = [];
        foreach ($this->timeline['sessions'] as $session) {
            if (($session['zones'][$zone] ?? 0.0) >= $visible) {
                $stimuli[date('Y-m-d', $session['anchor'])][] = $session['kind'];
            }
        }

        return array_map(function (int $day, int $i) use ($zone, $stimuli): array {
            $end = ($this->timeline['days'][$i + 1] ?? $this->timeline['to']) - 60;
            $at = $i === MuscleTimeline::PAST_DAYS ? $this->timeline['now'] : $end;
            $load = MuscleTimeline::loadAt($this->timeline, $zone, $at);

            return [
                'at' => $at,
                'load' => $load,
                'fill' => $this->rampFill($load),
                'height' => round(self::rampCurve($load), 3),
                'sessions' => $stimuli[date('Y-m-d', $day)] ?? [],
            ];
        }, $this->timeline['days'], array_keys($this->timeline['days']));
    }

    /** @return list<list<array{kind: string, family: string, minutes: int|null}>> */
    private function buildSessionDays(): array
    {
        $days = array_fill_keys(array_map(fn (int $day): string => date('Y-m-d', $day), $this->timeline['days']), []);
        $seen = [];
        foreach ($this->timeline['sessions'] as $session) {
            $day = date('Y-m-d', $session['anchor']);
            // One past midnight is booked on both of its days.
            if (isset($days[$day]) && ! isset($seen[$session['id']])) {
                $days[$day][] = array_intersect_key($session, ['kind' => 1, 'family' => 1, 'minutes' => 1]);
            }
            $seen[$session['id']] = true;
        }

        return array_values($days);
    }

    /** When a zone holds nothing back any more: "frei" or "Mo 23 Uhr". */
    public function clock(int $freeAt): string
    {
        return $freeAt <= $this->timeline['now'] ? __('ready') : MuscleTimeline::clock($this->timeline, $freeAt);
    }

    /** A day on the axis the way its column is named, "Mo 14.12.". */
    public function dayName(int $day): string
    {
        return Carbon::createFromTimestamp($day, $this->timeline['tz'])->isoFormat(__('dd MM/DD'));
    }

    /**
     * What clock() and dayName() say, for the moments the browser asks about.
     *
     * @return array{now: string, free: string, from: string, atOnce: string, projection: string, measured: string, estimated: string, sessions: array{string, string}, before: array{string, string, string}, clock: string, weekdays: list<string>, days: list<string>, setsScale: int}
     */
    public function moments(): array
    {
        return [
            'now' => __('Now'),
            'free' => __('ready'),
            'from' => __('from :moment'),
            'atOnce' => __('right away'),
            'projection' => __('Projection'),
            'measured' => __(':percent % measured'),
            'estimated' => __(':percent % measured, rest estimated'),
            'sessions' => [__('from :count session'), __('from :count sessions')],
            // Counted from the moment shown, which "today" would misname.
            'before' => [__('on that day'), __('on the day before'), __(':days days before')],
            'clock' => __(':day :hour:00'),
            'weekdays' => array_map(fn (int $i): string => now()->startOfWeek(Carbon::SUNDAY)->addDays($i)->isoFormat('dd'), range(0, 6)),
            'days' => array_map($this->dayName(...), $this->timeline['days'] ?? []),
            'setsScale' => self::SETS_SCALE,
        ];
    }

    /**
     * The words resources/js/body-stage.js writes beside the figure.
     *
     * @return array{sides: list<string>, free: string, sets: array{string, string}, days: array{string, string}, onDays: array{string, string}, loaded: string, minutes: string, zone: string}
     */
    public function stageWords(): array
    {
        return [
            'sides' => [__('Front view'), __('Right side'), __('Back view'), __('Left side')],
            'free' => __('ready :day :hour:00'),
            // What is counted in a window, for one of it and for more.
            'sets' => [__('1 set'), __(':sets sets')],
            'days' => [__('1 day'), __(':days days')],
            'onDays' => [__('on one day'), __('on :days days')],
            'loaded' => __('with load'),
            'minutes' => __(':minutes min'),
            'zone' => __(':zone: :band, :percent % fresh'),
        ];
    }

    /**
     * The time axis the way it is drawn, on the page and in a chat: its days
     * and its sessions in percent of its length, a session as high as its
     * load against the heaviest one. Days are named in the words of the
     * reader, in the zone they were trained in: two letters where they fit,
     * the first of them where they do not.
     *
     * @return array{now: float, days: list<array{left: float, width: float, name: array{string, string}, today: bool, ahead: bool, week: bool}>, marks: list<array{id: string, left: float, rise: float, family: string}>}
     */
    public function axis(): array
    {
        ['from' => $from, 'now' => $now, 'to' => $to, 'tz' => $tz, 'days' => $days] = $this->timeline;
        $share = fn (int $seconds): float => round(100 * $seconds / ($to - $from), 3);
        $sessions = array_filter($this->timeline['sessions'], fn (array $session): bool => $session['at'] >= $from);
        $points = fn (array $session): float => array_sum($session['zones']);
        $heaviest = max([1, ...array_map($points, $sessions)]);

        return [
            'now' => $share($now - $from),
            'days' => array_map(function (int $day, int $i) use ($days, $from, $to, $tz, $share): array {
                $name = Carbon::createFromTimestamp($day, $tz)->locale(app()->getLocale())->minDayName;

                return [
                    'left' => $share($day - $from),
                    'width' => $share(($days[$i + 1] ?? $to) - $day),
                    'name' => [mb_substr($name, 0, 1), mb_substr($name, 1)],
                    'today' => $i === MuscleTimeline::PAST_DAYS,
                    'ahead' => $i > MuscleTimeline::PAST_DAYS,
                    'week' => date('N', $day) === '1',
                ];
            }, $days, array_keys($days)),
            'marks' => array_values(array_map(fn (array $session): array => [
                'id' => $session['id'],
                'left' => $share(min($session['at'], $now) - $from),
                'rise' => round($points($session) / $heaviest, 3),
                'family' => $session['family'],
            ], $sessions)),
        ];
    }

    /**
     * Width of a caption pill, estimated from the glyph count of its two
     * lines. The template draws the pill with this number and the viewBox
     * reserves room with the same one, so the drawn box and the reserved
     * box cannot drift apart.
     */
    public function captionWidth(string $name, string $statusWord): float
    {
        return max(mb_strlen($name) * 3.9, mb_strlen($statusWord) * 3.2) + 10;
    }

    /** Left edge of a caption pill, on whichever side of the figure it sits. */
    public function captionX(array $finding, float $width): float
    {
        $fig = $this->sides['anterior']['figure'];

        return $finding['side'] === 'right'
            ? $fig['x'] + $fig['w'] + self::PILL_GAP
            : $fig['x'] - self::PILL_GAP - $width;
    }

    /**
     * Room the caption pills need beside the silhouette. Derived from the
     * labels instead of guessed: the clip happens in figure units, so a
     * fixed margin that is too narrow cuts the widest pill off at every
     * screen size. The longest status word counts for every pill, so the
     * day's readings can never change the scale of the figure, and the
     * margin stays symmetric so the figure keeps sitting centred above
     * its caption.
     */
    private function pillMargin(): float
    {
        $longestStatus = array_reduce(
            $this->statusLabels,
            fn (string $carry, string $word) => mb_strlen($word) > mb_strlen($carry) ? $word : $carry,
            '',
        );

        $widest = max(array_map(
            fn (array $finding) => $this->captionWidth($finding['name'], $longestStatus),
            $this->findings,
        ));

        return self::PILL_GAP + $widest + self::PILL_CLEARANCE;
    }

    /** Fill color for a zone: neutral when fresh, sequential blue with load. */
    public function fill(string $zone): string
    {
        $data = $this->freshness[$zone] ?? null;
        if (! $data) {
            return 'var(--map-neutral)';
        }

        return $this->rampFill(100 - $data['freshness']);
    }

    /**
     * The ramp step for a 0..100 load reading. Repeated for the time axis
     * in resources/js/muscle-model.js, off the constants state() ships.
     */
    private function rampFill(float $load): string
    {
        $load = max(0.0, min(100.0, $load));
        if ($load < self::NEUTRAL_BELOW) {
            return 'var(--map-neutral)';
        }
        // Buckets over the loaded range, but not equal-width ones. Dividing
        // by RAMP_STEPS - 1 would stretch nine buckets across the whole
        // range and leave the tenth reachable only at exactly 100, which
        // made the darkest colour a synonym for "hit the calibration
        // ceiling".
        $idx = min(self::RAMP_STEPS - 1, (int) floor(self::rampCurve($load) * self::RAMP_STEPS));

        return "var(--load-{$idx})";
    }

    /**
     * Where a 0..100 load sits on the ramp, as 0..1.
     *
     * Load is measured against the athlete's hardest zone-day of the last
     * ninety days, so 100 is an outlier by construction and an ordinary
     * day lands under 40. Spread linearly, that put every normal reading
     * in the bottom four steps and left six colours unreachable. The
     * exponent bends the ramp so the range that actually occurs gets the
     * resolution, without touching the order or making the mapping depend
     * on the day: one colour still means one load, today and next month.
     */
    private static function rampCurve(float $load): float
    {
        $load = max(0.0, min(100.0, $load));
        if ($load <= self::NEUTRAL_BELOW) {
            return 0.0;
        }

        return (($load - self::NEUTRAL_BELOW) / (100 - self::NEUTRAL_BELOW)) ** self::RAMP_GAMMA;
    }

    /**
     * Where a freshness is written under the legend, in percent of its
     * strip. On the curve the fills are bucketed by, so the ticks bunch to
     * the right: most of the strip covers the loads that actually occur.
     */
    public static function tickAt(int $freshness): float
    {
        $load = 100 - $freshness;
        $neutral = 100 / (self::RAMP_STEPS + 1);

        return round($load < self::NEUTRAL_BELOW
            ? $load / self::NEUTRAL_BELOW * $neutral
            : $neutral + self::rampCurve($load) * (100 - $neutral), 2);
    }

    /**
     * The load each step of the ramp stands for in its middle: rampCurve()
     * turned around, so a curve over load can be filled with the very scale
     * the zones are painted with.
     *
     * @return list<float>
     */
    public static function rampLoads(): array
    {
        return array_map(
            fn (int $step): float => round(self::NEUTRAL_BELOW + (100 - self::NEUTRAL_BELOW) * (($step + 0.5) / self::RAMP_STEPS) ** (1 / self::RAMP_GAMMA), 1),
            range(0, self::RAMP_STEPS - 1),
        );
    }

    /**
     * Load per volume window, on the same 0..100 the freshness reading
     * uses. Freshness is calibrated against the athlete's hardest zone-day;
     * a window is relative to its own loudest zone. Two different
     * questions, so the legend names the window on screen rather than
     * letting one colour mean both.
     *
     * @return array<string, float>
     */
    private function volumeLoad(string $zone): array
    {
        $loads = [];
        foreach (MuscleFreshness::WINDOWS as $span) {
            $volume = (float) ($this->freshness[$zone]['windows'][$span]['volume'] ?? 0);
            $ceiling = (float) ($this->volumeCeiling[$span] ?? 0);
            $loads[(string) $span] = $ceiling > 0 ? round(100 * $volume / $ceiling, 1) : 0.0;
        }

        return $loads;
    }

    /**
     * One entry per labeled zone for the detail panel and the chip list.
     * Zones without history stay minimal on purpose: no freshness value
     * must ever be attached to them, "unknown" is not "recovered".
     */
    private function buildZones(): array
    {
        $zones = [];
        foreach ($this->zoneLabels as $zone => $label) {
            $data = $this->freshness[$zone] ?? null;
            $symptom = $this->symptoms[$zone] ?? null;
            $hasData = (bool) ($data['hasData'] ?? false);
            $entry = [
                'label' => $label,
                'hasData' => $hasData,
                'symptom' => $symptom === null ? null : [...$symptom, 'date' => Carbon::parse($symptom['date'])->isoFormat(__('dd MM/DD'))],
            ];
            if ($hasData) {
                $freshness = (int) $data['freshness'];
                $daysSince = max(0, (int) Carbon::parse($data['lastTrained'])->startOfDay()->diffInDays(now()->startOfDay()));
                $band = $this->band($freshness);
                $entry += [
                    'freshness' => $freshness,
                    // The band is the primary reading, the percentage the
                    // secondary one: a decayed estimate calibrated against
                    // 90 days of one athlete's history cannot carry the
                    // precision a two-digit number implies.
                    'band' => $band,
                    'bandLabel' => $this->bandLabels()[$band],
                    // Second channel, never a second colour scale: the blue
                    // ramp stays the one carrier of "how much load", and a
                    // zone that needs a decision today gets an edge instead.
                    'flagged' => $freshness < self::SPENT_BELOW,
                    'daysSince' => $daysSince,
                    'windows' => $data['windows'],
                    'freeAt' => $this->timeline === null
                        ? null
                        : MuscleTimeline::freeAt($this->timeline, $zone, MuscleFreshness::FREE_FROM, $this->timeline['now']),
                    // The colour the first paint carries, before the page
                    // has a script to compute one.
                    'fill' => $this->fill($zone),
                    'volumeLoad' => $this->volumeLoad($zone),
                ];
            }
            $zones[$zone] = $entry;
        }

        return $zones;
    }

    /** @return array<string, string> */
    public function bandLabels(): array
    {
        return [
            'fresh' => __('fresh'),
            'loaded' => __('loaded'),
            'worked' => __('worked hard'),
            'spent' => __('barely recovered'),
        ];
    }

    /** The four readings the zone detail leads with, see advice(). */
    private function band(int $freshness): string
    {
        return array_find_key(self::BANDS, fn (int $from): bool => $freshness >= $from);
    }

    /**
     * What the page holds as state: the readings, the words for them and
     * the one set of thresholds both sides judge by. The client state in
     * resources/js/body-map.js is built from exactly this and nothing else.
     *
     * @return array<string, mixed>
     */
    public function state(): array
    {
        return [
            'zones' => $this->zones,
            'systems' => $this->systems,
            'statusLabels' => $this->statusLabels,
            'timeline' => $this->timeline,
            'scale' => [
                'steps' => self::RAMP_STEPS,
                'gamma' => self::RAMP_GAMMA,
                'neutralBelow' => self::NEUTRAL_BELOW,
                'bands' => self::BANDS,
                'bandLabels' => $this->bandLabels(),
                'freeFrom' => MuscleFreshness::FREE_FROM,
            ],
            'locale' => str_replace('_', '-', app()->getLocale()),
            'words' => [
                'today' => __('today'),
                'yesterday' => __('yesterday'),
                'daysAgo' => __(':days days ago'),
            ],
        ];
    }

    /**
     * Two lists, not one: zones with history ranked by rising freshness,
     * and the zones Garmin never reported. A ranking orders one quantity,
     * and "unknown" is not a smaller value of that quantity, so mixing the
     * two would invite reading the tail of the list as "least loaded".
     *
     * @return array{0: list<string>, 1: list<string>}
     */
    private function splitZones(): array
    {
        $withData = [];
        $without = [];
        foreach ($this->zones as $zone => $entry) {
            if ($entry['hasData']) {
                $withData[$zone] = $entry['freshness'];
            } else {
                $without[] = $zone;
            }
        }
        asort($withData);

        return [array_keys($withData), $without];
    }

    /**
     * What each reading leaves room for, as a directive: the zone detail has
     * to end in a training decision, not in a number. On the level of the
     * muscle only; whether the day allows it is the watch's verdict.
     *
     * @return array<string, string>
     */
    public function advice(): array
    {
        return [
            'fresh' => __('Heavy sets possible'),
            'loaded' => __('Normal training, no maximum attempt'),
            'worked' => __('Technique or light volume'),
            'spent' => __('Rest or easy movement'),
        ];
    }

    public function render(): View
    {
        return view('components.body-map');
    }
}
