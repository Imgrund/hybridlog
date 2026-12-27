<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Models\User;

/** A session in the mirror as the fetcher leaves it, an hour long. */
trait SeedsSessions
{
    protected function seedSession(int $id, int $hoursAgo = 2, string $type = 'strength_training', ?User $for = null): void
    {
        $start = now()->subHours($hoursAgo);
        $this->seedMirror('activities', [[
            'id' => $id,
            'date' => $start->toDateString(),
            'start_local' => $start->format('Y-m-d H:i:s'),
            'type_key' => $type,
            'duration_s' => 3600.0,
            'training_load' => 120.0,
        ]], $for);

        if ($type === 'strength_training') {
            $this->seedMirror('strength_sets', array_map(fn (int $set): array => [
                'activity_id' => $id,
                'set_index' => $set,
                'exercise_category' => 'SQUAT',
                'set_type' => 'ACTIVE',
                'reps' => 5,
                'weight_g' => 80_000.0,
                'start_local' => $start->copy()->addMinutes(5 * $set)->format('Y-m-d H:i:s'),
            ], range(1, 6)), $for);
        }
    }
}
