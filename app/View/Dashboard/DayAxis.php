<?php

declare(strict_types=1);

namespace App\View\Dashboard;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The days every day-based chart of the load tab is drawn on. One axis for
 * all of them is what lets a single cursor stand in each: a day sits at the
 * same place in every chart, whatever that chart plots on it.
 */
final readonly class DayAxis
{
    /** From this many days on the names of the months touch on a phone. */
    public const CROWDED = 240;

    /** @param  non-empty-list<string>  $dates  consecutive, the last one is today */
    private function __construct(public array $dates) {}

    /** The last $days days, or as many of them as the log reaches back. */
    public static function last(int $days, ?string $oldest): self
    {
        $today = CarbonImmutable::today();
        $cursor = $today->subDays($days - 1);
        if ($oldest !== null && $oldest > $cursor->toDateString()) {
            $cursor = CarbonImmutable::parse($oldest)->min($today);
        }

        $dates = [];
        for (; $cursor <= $today; $cursor = $cursor->addDay()) {
            $dates[] = $cursor->toDateString();
        }

        return new self($dates);
    }

    /**
     * One slot per day, null where the mirror has no reading. Rows outside
     * the axis fall away.
     *
     * @return list<float|null>
     */
    public function readings(Collection $rows, string $column): array
    {
        $byDate = $rows->keyBy('date');

        return array_map(
            fn (string $date): ?float => isset($byDate[$date]->{$column}) ? (float) $byDate[$date]->{$column} : null,
            $this->dates,
        );
    }

    /**
     * Where the axis is ruled: every day, every Monday, twice a month or every
     * month. At the right end a word has no room any more, so the line stands
     * there without one. A minor word gives way on a narrow card.
     *
     * @return list<array{day: int, label: string, minor: bool}>
     */
    public function ticks(): array
    {
        $count = count($this->dates);
        $labelled = $count * match (true) {
            $count <= 10 => 1,
            $count <= 45 => 0.88,
            default => 0.94,
        };
        $ticks = [];
        foreach ($this->dates as $i => $date) {
            $day = CarbonImmutable::parse($date);
            $label = match (true) {
                $count <= 10 => $day->isoFormat('dd'),
                $count <= 45 => $day->isMonday() ? $day->isoFormat(__('MMM D')) : null,
                $day->day === 1 => self::month($day),
                $count <= 120 && $day->day === 15 => $day->isoFormat('Do'),
                default => null,
            };
            if ($label !== null) {
                $ticks[] = ['day' => $i, 'label' => $i < $labelled ? $label : ''];
            }
        }
        $crowded = ($count > 34 && $count <= 45) || $count > self::CROWDED;

        return array_map(
            fn (array $tick, int $i): array => $tick + ['minor' => $crowded && self::minor($i, count($ticks))],
            $ticks,
            array_keys($ticks),
        );
    }

    /** Every second of a row of names, counted from the end: the last one has the least room. */
    public static function minor(int $i, int $count): bool
    {
        return ($count - $i) % 2 === 1;
    }

    /** Three letters for every month: "Dez", where Carbon's own short form is "Dez." and "März". */
    public static function month(CarbonImmutable $day): string
    {
        return mb_substr($day->isoFormat('MMMM'), 0, 3);
    }
}
