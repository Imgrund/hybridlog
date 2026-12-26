<?php

declare(strict_types=1);

namespace App\View\Dashboard;

use App\Garmin\NumberFormat;
use App\Garmin\Weather;
use Illuminate\Support\Collection;

/**
 * What the athlete's own history says about heat, as figures a card can set
 * beside its chart. Most of the time that is nothing: every split stays
 * silent until the mirror holds enough days or sessions, and each figure
 * carries how many it was read over, because the reader is the one who has to
 * decide what three warm nights mean.
 *
 * A split without a difference is a finding of its own. The question is asked
 * on a bad morning, and "it was the heat" is the first thing anyone reaches
 * for.
 */
final class HeatFacts
{
    public function __construct(private readonly Weather $weather) {}

    /** @return array{mornings: list<array{label: string, value: string, note: string}>, sessions: list<array{label: string, value: string, note: string}>, outlook: list<array{label: string, value: string, note: string}>} */
    public function read(Collection $dayRows, Collection $hrv, Collection $activities, Collection $hours): array
    {
        if ($hours->isEmpty()) {
            return ['mornings' => [], 'sessions' => [], 'outlook' => []];
        }

        return [
            'mornings' => $this->mornings($this->weather->recoveryByHeat($dayRows, $hrv, $hours) ?? []),
            'sessions' => $this->sessions($this->weather->sessionStrainByHeat($activities, $hours)),
            'outlook' => $this->outlook($this->weather->outlook($hours), $this->weather->fluidByHeat($dayRows, $hours)),
        ];
    }

    /** @param  array{rhr?: ?array, hrv?: ?array}  $split */
    private function mornings(array $split): array
    {
        $parts = [
            [$split['rhr'] ?? null, __('Resting HR after warm days'), 'bpm'],
            [$split['hrv'] ?? null, __('HRV after warm days'), 'ms'],
        ];

        return array_values(array_map(
            fn (array $part): array => [
                'label' => $part[1],
                'value' => $this->difference($part[0], $part[2]),
                'note' => __('median, :warm warm against :cool cool days', [
                    'warm' => $part[0]['contrast']['warmN'], 'cool' => $part[0]['contrast']['coolN'],
                ]),
            ],
            array_filter($parts, fn (array $part): bool => $part[0] !== null),
        ));
    }

    private function sessions(?array $split): array
    {
        return $split === null ? [] : [[
            'label' => __('HIIT pulse in the heat'),
            'value' => $this->difference($split, 'bpm'),
            'note' => __('median, :warm against :cool sessions, from :cut °C felt', [
                'warm' => $split['contrast']['warmN'],
                'cool' => $split['contrast']['coolN'],
                'cut' => NumberFormat::format($split['contrast']['cut'], 1),
            ]),
        ]];
    }

    /**
     * Only a day that stands out against the athlete's own year: a forecast
     * belongs into a weather app.
     *
     * @param  array<int, array{offset: int, apparent: float, peak: ?float, outlier: ?string}>  $ahead
     */
    private function outlook(array $ahead, ?array $fluid): array
    {
        $hot = collect($ahead)->firstWhere('outlier', 'high');
        if ($hot === null) {
            return [];
        }
        $notes = array_filter([
            __('warmest fifth of your days'),
            $hot['peak'] === null ? null : __('peak :value °C', ['value' => NumberFormat::format($hot['peak'], 1)]),
            $fluid === null ? null : __('drinking goal then :goal ml', ['goal' => NumberFormat::format($fluid['goal']['warm'])]),
        ]);

        return [[
            'label' => $hot['offset'] === 1 ? __('Tomorrow') : __('The day after'),
            'value' => __(':value °C felt', ['value' => NumberFormat::format($hot['apparent'], 1)]),
            'note' => implode(' · ', $notes),
        ]];
    }

    /** Below what the split itself calls material the figure is noise, and a sign in front of it would invite an adjustment. */
    private function difference(array $split, string $unit): string
    {
        return $split['material']
            ? NumberFormat::signed($split['contrast']['difference']).' '.$unit
            : __('no difference');
    }
}
