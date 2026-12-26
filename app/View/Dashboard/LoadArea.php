<?php

declare(strict_types=1);

namespace App\View\Dashboard;

use App\Garmin\Stimulus;
use App\Garmin\StrengthProgression;
use App\Garmin\TrainingLoad;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * What the load tab shows for one display window, one entry per card. Plain
 * arrays all the way down: the model is cached as it is and drawn twice, by
 * the page and by the range switch.
 */
final class LoadArea
{
    /** The cards by the name of their partial; a range switch swaps each of them. */
    public const CARDS = ['ratio', 'form', 'calendar', 'hrv', 'weeks', 'strength', 'effect'];

    public const CALENDAR_WEEKS = 13;

    /** Below eight bars a trend cannot be read, however short the window. */
    private const MIN_WEEKS = 8;

    /** The minutes a week the guideline asks for, the vigorous ones counted twice. */
    private const INTENSITY_CORRIDOR = [150, 300];

    public function __construct(
        private readonly TrainingLoad $trainingLoad,
        private readonly StrengthProgression $progression,
    ) {}

    /**
     * @param  array{dates: list<string>, ctl: list<float>, atl: list<float>, tsb: list<float>, dailyLoad: array<string, float>, modelStart: string|null}  $model  over the whole history: a window must never restart it
     * @param  array<string, ?list<array{label: string, value: string, note: string}>>  $heat
     * @return array<string, mixed>|null null while the mirror holds nothing this tab could draw
     */
    public function build(
        int $range,
        array $model,
        Collection $dayRows,
        Collection $hrv,
        Collection $activities,
        Collection $trainingStatus,
        Collection $strengthSets,
        array $heat = [],
    ): ?array {
        if ($activities->isEmpty() && $hrv->isEmpty()) {
            return null;
        }
        $oldest = collect([$dayRows, $hrv, $activities])->map(fn (Collection $rows) => $rows->min('date'))->filter()->min();

        $window = DayAxis::last($range, $oldest);
        $days = count($window->dates);
        // The calendar reaches further back than a short window, and pointing
        // at one of its days asks every card what it says about that day.
        $reach = DayAxis::last(max($range, self::CALENDAR_WEEKS * 7), $oldest);
        $course = $this->trainingLoad->acwrCourse($trainingStatus, $model['dailyLoad'], $reach->dates);
        $series = [
            'ratio' => array_column($course, 'value'),
            'acute' => array_column($course, 'acute'),
            'chronic' => array_column($course, 'chronic'),
            'fitness' => self::modelled($reach, $model, 'ctl'),
            'fatigue' => self::modelled($reach, $model, 'atl'),
            'form' => self::modelled($reach, $model, 'tsb'),
            'night' => $reach->readings($hrv, 'last_night_avg'),
            'mean' => $reach->readings($hrv, 'weekly_avg'),
            'rhr' => $reach->readings($dayRows, 'resting_hr'),
        ];
        $seen = array_map(fn (array $values): array => array_slice($values, -$days), $series);
        $sessions = $this->sessions($activities, $reach->dates[0]);
        $weeks = $this->weeks($range, $oldest, $activities, $dayRows);
        $strength = $strengthSets->isEmpty()
            ? null
            : $this->strength($this->progression->weekly($strengthSets, self::weekCount($range)));

        return [
            'days' => $days,
            'ticks' => $window->ticks(),
            'ratio' => $this->ratio($seen['ratio'], $trainingStatus, $model['dailyLoad']),
            'form' => array_intersect_key($seen, ['fitness' => 0, 'fatigue' => 0, 'form' => 0]) + [
                'warmup' => $this->warmup($window, $model['modelStart']),
                'sessions' => $sessions,
            ],
            'calendar' => $this->calendar($sessions),
            'hrv' => $this->hrv($window, $hrv, $seen) + ['heat' => $heat['mornings'] ?? []],
            'weeks' => $weeks,
            'strength' => $strength,
            'effect' => $this->effect($sessions, $days) + [
                'heat' => array_merge($heat['sessions'] ?? [], $heat['outlook'] ?? []),
            ],
            'cursor' => $this->cursor($reach, $series, $sessions, $weeks['weeks'], $strength['rows'] ?? []),
        ];
    }

    /**
     * The figures behind the cursor, newest first: the index is how many days
     * back a figure lies, the one coordinate all cards share.
     *
     * @return array<string, mixed>
     */
    private function cursor(DayAxis $reach, array $series, array $sessions, array $weeks, array $exercises): array
    {
        return array_map(array_reverse(...), $series) + [
            'status' => array_reverse(array_map(TrainingLoad::acwrStatus(...), $series['ratio'])),
            'names' => array_reverse(array_map(self::dayName(...), $reach->dates)),
            'sessions' => array_map(fn (array $day): array => array_map(array_values(...), $day), $sessions),
            // Days since Monday: what turns a number of days into weeks.
            'weekday' => CarbonImmutable::today()->dayOfWeekIso - 1,
            'weeks' => array_reverse(array_map(fn (array $week): array => [
                $week['name'], $week['strength'], $week['moderate'] === null ? null : $week['moderate'] + $week['vigorous'],
            ], $weeks)),
            'exercises' => array_map(fn (array $row): array => array_reverse($row['values']), $exercises),
        ];
    }

    /** A day the way every card names it: "Do 24.12.". */
    public static function dayName(string $date): string
    {
        return CarbonImmutable::parse($date)->isoFormat(__('dd MM/DD'));
    }

    /**
     * Every recorded session by how many days back it lies. Loads are rounded
     * here and added up afterwards, so that a day and a week are the sum of
     * what is printed.
     *
     * @return array<int, list<array{family: string, label: string, load: int|null, minutes: int|null, pulse: int|null, aerobic: float|null, anaerobic: float|null}>>
     */
    private function sessions(Collection $activities, string $from): array
    {
        $today = CarbonImmutable::today();
        $days = [];
        foreach ($activities as $a) {
            if ($a->date === null || $a->date < $from || $a->date > $today->toDateString()) {
                continue;
            }
            $days[(int) CarbonImmutable::parse($a->date)->diffInDays($today)][] = [
                'family' => Stimulus::family($a->type_key),
                'label' => Stimulus::label($a),
                'load' => $a->training_load ? (int) round((float) $a->training_load) : null,
                'minutes' => $a->duration_s ? (int) round($a->duration_s / 60) : null,
                'pulse' => $a->avg_hr ? (int) $a->avg_hr : null,
                'aerobic' => $a->aerobic_te === null ? null : (float) $a->aerobic_te,
                'anaerobic' => $a->anaerobic_te === null ? null : (float) $a->anaerobic_te,
            ];
        }
        ksort($days);

        return $days;
    }

    /** @param  list<array{load: int|null}>  $sessions */
    public static function load(array $sessions): int
    {
        return array_sum(array_column($sessions, 'load'));
    }

    /** @return list<float|null> null on the days before the model saw its first load */
    private static function modelled(DayAxis $axis, array $model, string $series): array
    {
        $start = $model['modelStart'];
        $at = array_flip($model['dates']);

        return array_map(
            fn (string $date): ?float => $start !== null && $date >= $start ? $model[$series][$at[$date]] : null,
            $axis->dates,
        );
    }

    /**
     * How many of the visible days still belong to the run-in. An average
     * over 42 days that started from zero is filling up for that long, and
     * its rise until then is no gain in fitness.
     */
    private function warmup(DayAxis $axis, ?string $start): int
    {
        if ($start === null) {
            return 0;
        }
        $settled = CarbonImmutable::parse($start)->addDays((int) TrainingLoad::CTL_TC)->toDateString();

        return count(array_filter($axis->dates, fn (string $date): bool => $date < $settled));
    }

    /**
     * @param  list<float|null>  $values
     * @return array<string, mixed>
     */
    private function ratio(array $values, Collection $trainingStatus, array $dailyLoad): array
    {
        $status = array_map(TrainingLoad::acwrStatus(...), $values);
        $now = $this->trainingLoad->acwr($trainingStatus, $dailyLoad);
        $measured = TrainingLoad::latestRatio($trainingStatus)?->date;

        return [
            'now' => $now,
            'status' => TrainingLoad::acwrStatus($now['value']),
            'asOf' => $measured === null || $measured === now()->toDateString() ? null : self::dayName($measured),
            'values' => $values,
            'inside' => count(array_keys($status, 'good', true)),
            'known' => count($status) - count(array_keys($status, 'unknown', true)),
        ];
    }

    /**
     * Thirteen weeks from Monday to Sunday, the running one last.
     *
     * @return array{weeks: list<array{number: int, month: string|null, back: list<int>, load: int}>, weekdays: list<string>, sessions: array<int, list<array<string, mixed>>>}
     */
    private function calendar(array $sessions): array
    {
        $today = CarbonImmutable::today();
        $first = $today->startOfWeek(CarbonInterface::MONDAY)->subWeeks(self::CALENDAR_WEEKS - 1);

        $weeks = [];
        for ($w = 0; $w < self::CALENDAR_WEEKS; $w++) {
            $monday = $first->addWeeks($w);
            // Negative for the days still ahead.
            $back = array_map(fn (int $d): int => (int) $monday->addDays($d)->diffInDays($today), range(0, 6));
            $weeks[] = [
                'number' => $monday->isoWeek,
                'month' => self::monthBegun($monday),
                'back' => $back,
                'load' => self::load(array_merge(...array_map(fn (int $b): array => $sessions[$b] ?? [], $back))),
            ];
        }

        return [
            'weeks' => $weeks,
            'weekdays' => array_map(fn (int $d): string => $first->addDays($d)->isoFormat('dddd'), range(0, 6)),
            'sessions' => $sessions,
            // Of the fullest day: the rows a list of sessions has to keep free.
            'crowd' => max([1, ...array_map(count(...), $sessions)]),
        ];
    }

    /** The month that begins in the week, named from its first day on and not before. */
    private static function monthBegun(CarbonImmutable $monday): ?string
    {
        $first = $monday->addDays(6)->startOfMonth();

        return $first->betweenIncluded($monday, CarbonImmutable::today()) ? DayAxis::month($first) : null;
    }

    /** @return array<string, mixed> */
    private function hrv(DayAxis $axis, Collection $hrv, array $seen): array
    {
        $low = $axis->readings($hrv, 'baseline_balanced_low');
        $high = $axis->readings($hrv, 'baseline_balanced_upper');

        return [
            'night' => $seen['night'],
            'mean' => $seen['mean'],
            'rhr' => $seen['rhr'],
            'low' => $low,
            'high' => $high,
            'where' => array_map(fn (?float $v, ?float $from, ?float $to): ?string => match (true) {
                $v === null || $from === null || $to === null => null,
                $v < $from => 'below',
                $v > $to => 'above',
                default => 'inside',
            }, $seen['night'], $low, $high),
        ];
    }

    /**
     * Strength load and intensity minutes over the same weeks. Both read the
     * grid from the same place, because the only thing the pair is there for
     * is a week of one standing over the same week of the other.
     *
     * @return array{weeks: list<array{name: string, month: string|null, strength: int, moderate: int|null, vigorous: int|null}>, corridor: array{int, int}}
     */
    private function weeks(int $range, string $oldest, Collection $activities, Collection $dayRows): array
    {
        $key = fn (string $date): string => CarbonImmutable::parse($date)->format('o-W');
        $strength = $activities->whereNotNull('date')
            ->filter(fn (object $a): bool => Stimulus::bucket($a->type_key) === 'strength')
            ->groupBy(fn (object $a): string => $key($a->date))
            ->map(fn (Collection $week): int => $week->sum(fn (object $a): int => (int) round((float) $a->training_load)));
        // A day the watch never filled is not an inactive one.
        $minutes = $dayRows
            ->filter(fn (object $d): bool => $d->intensity_moderate_min !== null || $d->intensity_vigorous_min !== null)
            ->groupBy(fn (object $d): string => $key($d->date));

        $running = CarbonImmutable::today()->startOfWeek(CarbonInterface::MONDAY);
        $monday = $running->subWeeks(self::weekCount($range) - 1)
            ->max(CarbonImmutable::parse($oldest)->startOfWeek(CarbonInterface::MONDAY));
        $weeks = [];
        for (; $monday <= $running; $monday = $monday->addWeek()) {
            $week = $monday->format('o-W');
            $weeks[] = [
                'name' => __('Week :week', ['week' => $monday->isoWeek]),
                'month' => self::monthBegun($monday),
                'strength' => $strength[$week] ?? 0,
                'moderate' => isset($minutes[$week]) ? (int) $minutes[$week]->sum('intensity_moderate_min') : null,
                // The guideline counts a vigorous minute twice, and so does
                // the total Garmin prints.
                'vigorous' => isset($minutes[$week]) ? 2 * (int) $minutes[$week]->sum('intensity_vigorous_min') : null,
            ];
        }

        return ['weeks' => $weeks, 'corridor' => self::INTENSITY_CORRIDOR];
    }

    /**
     * The three categories with the most sets, each in the one unit it can
     * answer in: the weekly top weight, or repetitions where the watch holds
     * no weights.
     *
     * @return array{rows: list<array<string, mixed>>, weeks: list<string>, others: int}
     */
    private function strength(array $model): array
    {
        $names = array_map(fn (string $week): string => __('Week :week', ['week' => (int) substr($week, 6)]), $model['weeks']);
        $rows = array_map(function (array $category) use ($names): array {
            $values = $category['weighted']
                ? $category['topKg']
                : array_map(fn (int $reps): ?int => $reps ?: null, $category['reps']);
            $known = array_filter($values, fn (int|float|null $v): bool => $v !== null);
            // The newest of equal bests: it is the one the athlete can repeat.
            $best = $known === [] ? null : max(array_keys($known, max($known), true));
            $last = array_key_last($known);

            return [
                'label' => StrengthProgression::label($category['key']),
                'unclassified' => $category['key'] === 'UNKNOWN',
                'weighted' => $category['weighted'],
                'values' => $values,
                'best' => $best === null ? null : ['week' => $best, 'value' => $known[$best], 'name' => $names[$best]],
                'last' => $last === null ? null : ['week' => $last, 'value' => $known[$last], 'name' => $names[$last]],
                'stagnation' => $category['stagnation'],
            ];
        }, array_slice($model['categories'], 0, 3));

        return ['rows' => $rows, 'weeks' => $names, 'others' => max(0, count($model['categories']) - 3)];
    }

    /**
     * Each session of the window once per system, in the step Firstbeat names
     * for its training effect. A zero is a reading ("this asked nothing of
     * that system"); only a session without both values stays out.
     *
     * @return array{sessions: list<array<string, mixed>>, aerobic: array<int, list<int>>, anaerobic: array<int, list<int>>}
     */
    private function effect(array $sessions, int $days): array
    {
        $scored = [];
        foreach ($sessions as $back => $day) {
            foreach ($day as $session) {
                if ($back < $days && $session['aerobic'] !== null && $session['anaerobic'] !== null) {
                    $scored[] = $session + ['back' => $back];
                }
            }
        }
        // By shape, so a step reads as so many of these and so many of those.
        $order = array_flip(array_keys(Stimulus::familyLabels()));
        usort($scored, fn (array $a, array $b): int => [$order[$a['family']], -$a['back']] <=> [$order[$b['family']], -$b['back']]);

        $steps = fn (string $system): array => array_map(
            fn (int $step): array => array_keys(array_filter($scored, fn (array $s): bool => (int) min(5, floor($s[$system])) === $step)),
            range(0, 5),
        );

        return ['sessions' => $scored, 'aerobic' => $steps('aerobic'), 'anaerobic' => $steps('anaerobic')];
    }

    private static function weekCount(int $range): int
    {
        return max(self::MIN_WEEKS, (int) ceil($range / 7));
    }
}
