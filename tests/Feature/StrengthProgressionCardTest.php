<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The progression card on the training surface, through the real mirror
 * schema. The seeded rows keep the live mirror's shape: sets ride on
 * HIIT activities more often than on strength ones, reps are counted,
 * weights are mostly absent and the category is mostly UNKNOWN.
 */
class StrengthProgressionCardTest extends TestCase
{
    use RefreshDatabase;

    /** @param  array<int, array{cat: ?string, reps: ?int, weight: ?float, type?: string}>  $sets */
    private function seedSession(int $id, string $date, array $sets, string $type = 'hiit'): void
    {
        $this->seedMirror('activities', [[
            'id' => $id,
            'date' => $date,
            'start_local' => $date.'T17:00:00.0',
            'type_key' => $type,
            'duration_s' => 2400.0,
        ]]);
        $this->seedMirror('strength_sets', collect($sets)->map(fn (array $set, int $i) => [
            'activity_id' => $id,
            'set_index' => $i,
            'exercise_category' => $set['cat'],
            'set_type' => $set['type'] ?? 'ACTIVE',
            'reps' => $set['reps'],
            'weight_g' => $set['weight'],
            'start_local' => $date.'T17:0'.$i.':00.0',
        ])->all());
    }

    /** A date this many whole weeks back, so the week grid stays deterministic. */
    private function weeksAgo(int $weeks): string
    {
        return date('Y-m-d', strtotime('-'.(7 * $weeks).' days'));
    }

    public function test_the_card_reads_recorded_sets_and_names_its_limits(): void
    {
        // The mirror's usual shape: a circuit session whose sets carry reps but no
        // weight, most of them unclassified, plus a REST row.
        $this->seedSession(1, $this->weeksAgo(2), [
            ['cat' => 'UNKNOWN', 'reps' => 12, 'weight' => null],
            ['cat' => 'UNKNOWN', 'reps' => 10, 'weight' => 0.0],
            ['cat' => 'FLYE', 'reps' => 8, 'weight' => null],
            ['cat' => null, 'reps' => 0, 'weight' => null, 'type' => 'REST'],
        ]);
        $this->seedSession(2, $this->weeksAgo(1), [
            ['cat' => 'UNKNOWN', 'reps' => 15, 'weight' => null],
        ]);

        $this->actingAs($this->athlete())->get('/')
            ->assertOk()
            ->assertSee('Strength progression')
            ->assertSeeInOrder(['Unclassified', '15', 'reps', 'Best', '22 reps'])
            // Two limits a reader has to know: only sessions with set data
            // are in here, and most circuit movements have no name.
            ->assertSeeInOrder(['Basis', 'Set data', 'circuits without it are missing'])
            ->assertSee('movements the watch cannot name');
    }

    public function test_weighted_movements_answer_in_kilograms_and_say_when_they_stand_still(): void
    {
        foreach ([4, 3, 2, 1] as $week) {
            $this->seedSession($week, $this->weeksAgo($week), [
                ['cat' => 'SQUAT', 'reps' => 5, 'weight' => 80_000.0],
            ], type: 'strength_training');
        }

        $this->actingAs($this->athlete())->get('/')
            ->assertOk()
            // The newest set is a week old, and the best must not claim to be fresher.
            ->assertSeeInOrder(['Squat', '80', 'kg', 'Best', '80 kg', 'Week '.(int) date('W', strtotime('-7 days')), 'unchanged for 4 weeks']);
    }

    public function test_three_movements_are_drawn_and_the_others_counted(): void
    {
        $this->seedSession(1, $this->weeksAgo(1), [
            ...array_fill(0, 4, ['cat' => 'UNKNOWN', 'reps' => 4, 'weight' => null]),
            ...array_fill(0, 3, ['cat' => 'FLYE', 'reps' => 8, 'weight' => null]),
            ...array_fill(0, 2, ['cat' => 'SQUAT', 'reps' => 5, 'weight' => null]),
            ['cat' => 'ROW', 'reps' => 20, 'weight' => null],
            ['cat' => 'SIT_UP', 'reps' => 15, 'weight' => null],
        ]);

        $card = $this->actingAs($this->athlete())->getJson('/api/dashboard/charts?days=30')->assertOk()->json('cards.strength');

        $this->assertSame(['Unclassified', 'Flye', 'Squat'], preg_match_all('/<h3>(.+?)<\/h3>/', $card, $rows) ? $rows[1] : []);
        $this->assertMatchesRegularExpression('/Most trained<\/dt><dd class="num">3 <small>of 5</', $card);
    }

    public function test_the_card_disappears_honestly_when_the_mirror_holds_no_sets(): void
    {
        $this->seedSession(1, $this->weeksAgo(1), []);

        $this->actingAs($this->athlete())->get('/')
            ->assertOk()
            ->assertSee('Training calendar')
            ->assertDontSee('Strength progression');
    }
}
