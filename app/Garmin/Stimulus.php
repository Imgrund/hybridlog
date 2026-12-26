<?php

namespace App\Garmin;

/**
 * What kind of training a session was. One shared answer, because the body
 * map, the load tab and the tools a chat reads all sort sessions by it, and
 * two lists drifting apart would let a hint and a chart disagree about what
 * counted as strength.
 */
class Stimulus
{
    /** The four parts a week of load is split into. */
    public static function bucket(?string $type): string
    {
        return match (true) {
            in_array($type, ['running', 'trail_running', 'treadmill_running'], true) => 'run',
            in_array($type, ['hiit', 'strength_training', 'indoor_cardio', 'fitness_equipment'], true) => 'strength',
            $type === 'multi_sport' => 'combo',
            default => 'other',
        };
    }

    /**
     * The four families a session is drawn as, one shape each. Finer than
     * bucket() on the strength side, because a circuit and a lifting session
     * leave different traces, and coarser among the endurance sports: four
     * shapes are what a mark of eight pixels can keep apart.
     */
    public static function family(?string $type): string
    {
        return match (true) {
            $type === 'strength_training' => 'strength',
            in_array($type, ['hiit', 'indoor_cardio', 'fitness_equipment', 'multi_sport'], true) => 'mixed',
            preg_match('/run|cycl|bik|ride|swim|row|hik|walk|ski/', (string) $type) === 1 => 'endurance',
            default => 'other',
        };
    }

    /**
     * The words the four families go by in a legend.
     *
     * @return array<string, string>
     */
    public static function familyLabels(): array
    {
        return [
            'strength' => __('Strength'),
            'mixed' => __('HIIT'),
            'endurance' => __('Endurance'),
            'other' => __('Other'),
        ];
    }

    /** The activity type in the words the surfaces use for it. */
    public static function kind(?string $type): string
    {
        return match ($type) {
            'hiit' => __('HIIT'),
            'strength_training' => __('Strength'),
            'running', 'treadmill_running', 'trail_running' => __('Run'),
            'walking', 'casual_walking' => __('Walk'),
            'hiking' => __('Hike'),
            'cycling', 'road_biking', 'indoor_cycling', 'mountain_biking', 'gravel_cycling' => __('Ride'),
            'lap_swimming', 'open_water_swimming' => __('Swim'),
            'indoor_rowing' => __('Row'),
            'multi_sport' => __('Combo'),
            'pilates' => __('Pilates'),
            'indoor_cardio', 'fitness_equipment' => __('Cardio'),
            default => __('Session'),
        };
    }

    /**
     * What to call one session. The activity type carries the meaning;
     * Garmin's auto-generated name does not, because it is the place plus
     * the sport in the device language ("Springfield Running") and three
     * rows reading "HIIT" tell the athlete nothing about which session did
     * what. What the athlete typed themselves sits behind a separator
     * ("Strength - 50 WB unbroken"), and that part is worth keeping. The
     * hyphen inside a word is none: "Zone-2 Run" is a run.
     *
     * A sport without a word of its own here goes by its name instead, the
     * only thing that says what it was.
     */
    public static function label(object $activity): string
    {
        $kind = self::kind($activity->type_key ?? null);
        $name = trim((string) ($activity->name ?? ''));

        return match (true) {
            $name !== '' && $kind === self::kind(null) => $name,
            preg_match('/[-:–—]\s+(\S.*)$/u', $name, $match) === 1 => $kind.': '.$match[1],
            default => $kind,
        };
    }
}
