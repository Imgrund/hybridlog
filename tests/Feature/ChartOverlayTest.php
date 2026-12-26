<?php

declare(strict_types=1);

namespace Tests\Feature;

use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Whether heavy weeks crowd out the engine work is read by looking down one
 * column, so a week of strength load has to stand over the same week of
 * intensity minutes, whichever of the two the log reaches further back for.
 */
class ChartOverlayTest extends TestCase
{
    use RefreshDatabase;

    public function test_strength_load_and_intensity_minutes_stand_in_the_column_of_their_week(): void
    {
        $week = fn (int $back): string => now()->startOfWeek()->subWeeks($back)->toDateString();
        $this->seedMirror('activities', [
            ['id' => 1, 'date' => $week(3), 'type_key' => 'strength_training', 'training_load' => 100.0],
            ['id' => 2, 'date' => $week(1), 'type_key' => 'hiit', 'training_load' => 140.0],
        ]);
        $this->seedMirror('days', [
            ['date' => $week(1), 'intensity_moderate_min' => 30, 'intensity_vigorous_min' => 45],
        ]);

        $document = new DOMDocument;
        libxml_use_internal_errors(true);
        $document->loadHTML($this->actingAs($this->athlete())->get('/')->assertOk()->getContent());
        libxml_clear_errors();
        $page = new DOMXPath($document);

        $strength = $minutes = [];
        foreach ($page->query('//*[@data-card="weeks"]//*[@data-week]') as $column) {
            $back = (int) $column->getAttribute('data-week');
            $strength[$back] = (float) substr($page->evaluate('string(./*[contains(@class, "week-load")]/@style)', $column), 5);
            $minutes[$back] = $page->query('./*[contains(@class, "week-minutes")]', $column)->length;
        }

        // A week without lifting is a zero. A week the watch never filled is
        // no idle one and stays without a bar.
        $this->assertSame([3, 2, 1, 0], array_keys($strength));
        $this->assertSame([0.0, true, 0.0, true], [$strength[0], $strength[1] > $strength[3], $strength[2], $strength[3] > 0]);
        $this->assertSame([3 => 0, 2 => 0, 1 => 1, 0 => 0], $minutes);

        preg_match('/__DASH__ = (.+);/', $page->evaluate('string(//script[contains(., "__DASH__")])'), $payload);
        // Vigorous minutes count twice, as in the guideline and on the watch.
        $this->assertSame(
            [[0, null], [140, 30 + 2 * 45], [0, null], [100, null]],
            array_map(fn (array $row): array => array_slice($row, 1), json_decode($payload[1], true)['cursor']['weeks']),
        );
    }
}
