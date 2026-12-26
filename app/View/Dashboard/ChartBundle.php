<?php

namespace App\View\Dashboard;

use App\Garmin\GarminData;
use App\Garmin\TrainingLoad;
use App\Garmin\Weather;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * The mirror rows of the dashboard page and what the load tab draws from
 * them, for one display window. The range switch asks for the same model and
 * gets the same partials the page was painted with.
 */
class ChartBundle
{
    /** Selectable display windows in days; requests are validated against this hard allowlist. */
    public const RANGES = [7, 30, 90, 365];

    public const DEFAULT_RANGE = 90;

    /** Longest display window; the rows behind the page always cover this much history. */
    public const MAX_RANGE_DAYS = 365;

    /**
     * History fed into the cumulative models (PMC EWMA, muscle freshness).
     * Wider than any display window, so switching the range can never
     * change what the models see.
     */
    private const ACTIVITY_HISTORY_DAYS = 400;

    public function __construct(
        private GarminData $garmin,
        private TrainingLoad $trainingLoad,
        private LoadArea $loadArea,
        private HeatFacts $heatFacts,
        private Weather $weather,
    ) {}

    /**
     * The longest window the range switch will offer, in days.
     *
     * A stage asks for a fixed number of days and the mirror either reaches
     * back that far or it does not. Four months of history has no year to
     * draw, and a 365 that quietly renders 125 days is worse than one that
     * says it cannot: the short line reads as a broken chart rather than as
     * a young log. Stages above this limit are rendered disabled, never
     * removed, because the shortfall is history and history accumulates. The
     * stage returns on its own, with nobody editing a list.
     *
     * The one exception is a mirror too young for even the shortest stage,
     * where gating would disable the whole control. A dead switch is worse
     * than a short chart, and a dashboard with barely a week in it says so
     * everywhere else already, so nothing is gated until the first stage is
     * within reach.
     */
    public function rangeLimit(): int
    {
        $span = $this->garmin->mirrorSpanDays();

        return $span >= min(self::RANGES) ? $span : self::MAX_RANGE_DAYS;
    }

    /**
     * The window the dashboard opens on: the usual default while the mirror
     * can draw it, otherwise the longest stage it can. Opening on a stage
     * that is itself disabled would leave the group reporting a selection
     * nobody can move off, and the first chart empty for no stated reason.
     */
    public function openingRange(int $limit): int
    {
        if ($limit >= self::DEFAULT_RANGE) {
            return self::DEFAULT_RANGE;
        }

        // Non-empty by construction: rangeLimit() only gates once the
        // shortest stage fits.
        return max(array_filter(self::RANGES, fn (int $r): bool => $r <= $limit));
    }

    public function chartResponse(Request $request): JsonResponse
    {
        // Hard allowlist: the request value itself never reaches a query or
        // any window math, only the matched constant does.
        $days = $request->integer('days');
        abort_unless(in_array($days, self::RANGES, true), 422);

        $area = $this->loadArea($days);

        return response()->json([
            'range' => $days,
            'cursor' => $area['cursor'] ?? null,
            // One markup source: the page is painted from the same partials.
            'cards' => $area === null ? [] : collect(LoadArea::CARDS)
                ->mapWithKeys(fn (string $card): array => [$card => view('partials.load.'.$card, ['area' => $area])->render()]),
        ]);
    }

    /**
     * The model of the load tab. The page and the range switch read the same
     * mirror, so the 400 days behind it are worked through once per fetch:
     * the fetch stamp is part of the key and new rows make a new entry. So is
     * the account, because two of them can carry the same stamp. Tests stay
     * uncached to keep their fixtures apart.
     *
     * Plain arrays only: a cache store may refuse to unserialize a class and
     * hand back __PHP_Incomplete_Class instead.
     *
     * @param  array{dayRows: Collection, hrv: Collection, activities: Collection}|null  $rows  whatever the caller has loaded already
     */
    public function loadArea(int $rangeDays, ?array $rows = null): ?array
    {
        $build = function () use ($rangeDays, $rows): ?array {
            ['dayRows' => $days, 'hrv' => $hrv, 'activities' => $activities] = $rows ?? $this->rows();

            return $this->loadArea->build(
                $rangeDays,
                $this->trainingLoad->series($activities, self::MAX_RANGE_DAYS),
                $days,
                $hrv,
                $activities,
                $this->garmin->trainingStatus(self::MAX_RANGE_DAYS),
                $this->garmin->strengthSets(self::MAX_RANGE_DAYS),
                $this->heatFacts->read($days, $hrv, $activities, $this->weather->hours(self::MAX_RANGE_DAYS)),
            );
        };
        if (app()->environment('testing')) {
            return $build();
        }

        return Cache::remember(implode(':', [
            'dashboard:load-area:v7', auth()->id(), $rangeDays, app()->getLocale(), now()->toDateString(),
            sha1((string) ($this->garmin->latestFetch() ?? 'never')),
        ]), now()->addMinutes(10), $build);
    }

    /**
     * The rows both tabs read.
     *
     * @return array{dayRows: Collection, hrv: Collection, activities: Collection}
     */
    public function rows(): array
    {
        return [
            'dayRows' => $this->garmin->days(self::MAX_RANGE_DAYS),
            'hrv' => $this->garmin->hrv(self::MAX_RANGE_DAYS),
            'activities' => $this->garmin->activities(self::ACTIVITY_HISTORY_DAYS),
        ];
    }
}
