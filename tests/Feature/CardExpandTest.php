<?php

declare(strict_types=1);

namespace Tests\Feature;

use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The training calendar prints the load of a week under the sessions it is
 * made of, and the card beside it draws the strength load of the same week.
 * Rounding happens per session, before the sum: a total rounded on its own
 * would be off by one from the figures above it, which is the one failure a
 * column of numbers cannot survive.
 */
class CardExpandTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_week_total_equals_the_sessions_printed_above_it(): void
    {
        $day = fn (int $weekday): string => now()->startOfWeek()->subWeek()->addDays($weekday)->toDateString();
        // Loads that only round the same way per session as in the sum when
        // the rounding comes first.
        $this->seedMirror('activities', [
            ['id' => 9001, 'date' => $day(0), 'type_key' => 'hiit', 'name' => 'Metcon', 'training_load' => 120.5],
            ['id' => 9002, 'date' => $day(3), 'type_key' => 'strength_training', 'name' => 'Lifting', 'training_load' => 90.5],
        ]);

        $document = new DOMDocument;
        libxml_use_internal_errors(true);
        $document->loadHTML($this->actingAs($this->athlete())->get('/')->assertOk()->getContent());
        libxml_clear_errors();
        $page = new DOMXPath($document);

        $calendar = '//*[@data-card="calendar"]//';
        $column = 1 + $page->query($calendar.'tfoot//td[@data-week="1"]/preceding-sibling::td')->length;
        $listed = 0;
        foreach ($page->query($calendar.'tbody//td['.$column.']/@aria-label') as $label) {
            $listed += preg_match('/ (\d+)$/', $label->textContent, $match) === 1 ? (int) $match[1] : 0;
        }

        $this->assertSame(121 + 91, $listed, 'the days of the week do not print its two sessions');
        $this->assertSame((string) $listed, trim($page->evaluate('string('.$calendar.'td[@data-week="1"])')));

        preg_match('/__DASH__ = (.+);/', $page->evaluate('string(//script[contains(., "__DASH__")])'), $payload);
        $this->assertSame($listed, json_decode($payload[1], true)['cursor']['weeks'][1][1], 'the strength load of the week disagrees with the calendar');
    }
}
