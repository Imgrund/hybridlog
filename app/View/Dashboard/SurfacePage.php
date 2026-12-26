<?php

namespace App\View\Dashboard;

use App\Demo\DemoMode;
use App\Garmin\DataQuality;
use App\Garmin\FetchTrigger;
use App\Garmin\GarminData;
use App\Garmin\Insights;
use App\Garmin\MuscleFreshness;
use App\Garmin\TrainingLoad;
use App\Models\SymptomLog;
use App\Models\User;
use App\View\Heartbeat;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Assembles the complete view payload of the one dashboard page. The
 * controller stays thin; everything the page needs (verdict inputs,
 * areas and tabs) is built here, on top of the chart bundle the range
 * switch also serves.
 */
class SurfacePage
{
    public function __construct(
        private GarminData $garmin,
        private MuscleFreshness $muscleFreshness,
        private Insights $insights,
        private ChartBundle $charts,
    ) {}

    public function render(): View
    {
        $rangeLimit = $this->charts->rangeLimit();
        $range = $this->charts->openingRange($rangeLimit);
        $rows = $this->charts->rows();
        ['dayRows' => $dayRows, 'hrv' => $hrv, 'activities' => $activities] = $rows;
        $sleep = $this->garmin->sleep(ChartBundle::MAX_RANGE_DAYS);
        $latestHrv = $hrv->last();
        $load = $this->charts->loadArea($range, $rows);

        $systems = $this->insights->systems(
            $dayRows, $sleep, $hrv, $latestHrv,
            // The ratio of the plate, so the heart system cannot quote another.
            $load['ratio']['now'] ?? ['value' => null, 'source' => 'computed', 'acute' => null, 'chronic' => null],
            $this->insights->sleepConsistency($sleep), $this->garmin->heartProfile()
        );
        // Early illness pattern: shown as a banner above the tabs and
        // hung into the body-map systems it is made of.
        $illness = $this->insights->illnessWarning($dayRows, $sleep, $latestHrv);
        $systems = $this->insights->applyIllnessWarning($systems, $illness);
        // Symptoms volunteered in the chat over the last 48 hours appear
        // ONLY as this context line on the banner, nowhere else.
        $illnessSymptomLine = null;
        if ($illness !== null) {
            $recent = SymptomLog::for(auth()->user())
                ->where('logged_at', '>=', now()->subHours(48))->orderByDesc('logged_at')->get();
            if ($recent->isNotEmpty()) {
                $dayWord = fn (string $d) => match ($d) {
                    now()->toDateString() => __('today'),
                    now()->subDay()->toDateString() => __('yesterday'),
                    default => __('the day before yesterday'),
                };
                $illnessSymptomLine = __('Also reported: :symptoms', [
                    'symptoms' => $recent->map(fn ($s) => $s->symptom.', '.$dayWord($s->date))->implode(' · '),
                ]);
            }
        }
        $freshness = $this->muscleFreshness->compute($this->garmin->strengthSets(90), $activities);

        $lastDay = $dayRows->last();

        // Anchor of the metabolism system: the fitness-age gap.
        $fitnessAge = $this->garmin->fitnessAge();

        // Loaded once for the three readers below: the metabolism system,
        // the weight tile and the body-composition marker.
        $bodyComp = $this->garmin->bodyComp();

        // Fifth body-map system: metabolism / longevity, anchored on the
        // fitness-age gap the cohort block below also builds on.
        $systems['metabolism'] = $this->insights->metabolism(
            $fitnessAge, $bodyComp->last(), $lastDay, $dayRows
        );

        $payload = [
            // What the page itself is painted with; dashboard.charts answers
            // with the same for any other window.
            'range' => $range,
            'rangeOptions' => ChartBundle::RANGES,
            'rangeLimit' => $rangeLimit,
            'chartsUrl' => route('dashboard.charts'),
            'cursor' => $load['cursor'] ?? null,
            // What a readout says once it speaks about another day than the
            // one the page was printed for.
            'words' => [
                'today' => __('Today'),
                'none' => __('no session'),
                'many' => trans_choice(':count session|:count sessions', 3, ['count' => ':count']),
                'load' => __('Load'),
                'fitness' => __('Fitness'),
                'fatigue' => __('Fatigue'),
                'form' => __('Form in the morning'),
                'aerobic' => __('aerobic'),
                'anaerobic' => __('anaerobic'),
                'ratio' => TrainingLoad::acwrWords(),
            ],
        ];

        $layout = $this->areaTabs();

        return view('dashboard', [
            'payload' => $payload,
            'load' => $load,
            'tabs' => $layout['tabs'],
            'rangeAware' => $layout['rangeAware'],
            'systems' => $systems,
            'illness' => $illness,
            'illnessSymptomLine' => $illnessSymptomLine,
            'freshness' => $freshness['zones'],
            // What the volume lens paints its ramp against, and the
            // reported complaints the map overlays on the zones.
            'volumeCeiling' => $freshness['volumeCeiling'] ?? [],
            'muscleTimeline' => $freshness['timeline'],
            'symptomZones' => SymptomLog::byZone(auth()->user()),
            // The pulse the drawn heart beats to, resolved once here so
            // the organ in the body map beats to the same reading the
            // HRV card prints.
            'heartbeat' => Heartbeat::from(
                $latestHrv?->weekly_avg,
                $latestHrv?->baseline_balanced_low,
                $latestHrv?->baseline_balanced_upper,
                $lastDay->resting_hr ?? null,
            ),
            'isDemo' => $this->garmin->isDemo(),
            // Two neighbouring facts that are not the same one: isDemo asks
            // the mirror whether its newest rows were seeded, demoMode asks
            // the installation whether it is the public shop window. A
            // laptop seeded for a look around is the first without being
            // the second, and the header says different things about each.
            'demoMode' => DemoMode::enabled(),
            'lastFetch' => $this->garmin->latestFetch(),
            // Not from the flash of the request that started it: a fetch
            // started anywhere else, the scheduled one included, is one
            // this page has to report too.
            'fetchRunning' => ($fetchRun = app(FetchTrigger::class)->currentRun()) !== null,
            // Counted here as well as in the poll, so a page opened (or
            // reloaded) in the middle of a first fetch says "day 34 of
            // 90" from its first paint instead of ten polled seconds of
            // saying nothing.
            'fetchProgress' => $this->garmin->fetchProgress($fetchRun),
            'watchSyncedAt' => $watchSyncedAt = $this->garmin->watchLastSync(),
            'dataStatus' => $dataStatus = $this->garmin->dataStatus(),
            // Whether the numbers below are standing on complete data. A
            // strip rather than a card: it qualifies everything on the
            // page, so it belongs above all of it and below none of it.
            'dataQuality' => app(DataQuality::class)->evaluate(
                $dayRows, $activities, $dataStatus, $watchSyncedAt
            ),
            'aiConnected' => self::aiConnected(auth()->user()),
        ]);
    }

    /**
     * The two fixed areas of the page. The stable ids remain the anchor
     * keys of old deep links (#koerperkarte, #belastung).
     *
     * @return array{tabs: array<int, array>, rangeAware: array<int, string>}
     */
    private function areaTabs(): array
    {
        $tabs = [];
        foreach ($this->areas() as $id => $area) {
            $tabs[] = [
                'id' => $id,
                'label' => $area['label'],
                'range' => $area['range'],
            ];
        }

        return [
            'tabs' => $tabs,
            'rangeAware' => array_values(array_column(array_filter($tabs, fn ($t) => $t['range']), 'id')),
        ];
    }

    /**
     * @return array<string, array{label: string, range: bool}>
     */
    private function areas(): array
    {
        return [
            'koerperkarte' => ['label' => __('Body map'), 'range' => false],
            'belastung' => ['label' => __('Load'), 'range' => true],
        ];
    }

    /**
     * Whether this user's connector can still act: an unrevoked,
     * unexpired access token, or an unexpired refresh token it could
     * trade in. Revoking both is exactly what "disconnect" does.
     * Refresh tokens carry no user_id of their own, so they are reached
     * through the access tokens they belong to.
     */
    public static function aiConnected(User $user): bool
    {
        $tokens = DB::table('oauth_access_tokens')->where('user_id', $user->id);

        return $tokens->clone()
            ->where('revoked', false)->where('expires_at', '>', now())->exists()
            || DB::table('oauth_refresh_tokens')
                ->whereIn('access_token_id', $tokens->clone()->select('id'))
                ->where('revoked', false)->where('expires_at', '>', now())->exists();
    }
}
