<?php

declare(strict_types=1);

namespace Tests\Feature;

use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** What the findings beside the figure may claim about a system. */
class BodyFindingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_a_system_nothing_was_measured_of_is_without_data(): void
    {
        // A watch that never estimates a VO2max still counts the pulse.
        $this->seedMirror('days', [['date' => now()->toDateString(), 'resting_hr' => 48]]);

        $page = HTMLDocument::createFromString($this->actingAs($this->athlete())->get('/')->assertOk()->getContent(), LIBXML_NOERROR);
        $rows = array_map(
            fn ($row): string => trim((string) preg_replace('/\s+/', ' ', $row->textContent)),
            iterator_to_array($page->querySelectorAll('.finding-row')),
        );

        $this->assertContains('Cardiovascular Resting heart rate today 48 bpm OK', $rows);
        // Nothing measured is no finding: no value and no OK either.
        $this->assertContains('Breathing no data', $rows);
    }
}
