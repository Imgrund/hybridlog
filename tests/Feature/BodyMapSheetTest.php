<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * On a phone the body map is taller than the screen, so a detail that opens
 * below it would push the body out of sight and leave the reader guessing
 * which part they just tapped. The detail therefore rides in a sheet over
 * the lower edge, and these tests hold what makes that sheet usable: the
 * map stays on screen, the sheet says what is open and how to close it, the
 * zone list stays walkable underneath, and the small zones keep a named way
 * out to the list further down.
 */
class BodyMapSheetTest extends TestCase
{
    use RefreshDatabase;

    private function render(): string
    {
        return $this->actingAs(User::factory()->create())->get('/')->getContent();
    }

    public function test_the_detail_turns_into_a_sheet_only_where_the_map_needs_the_room(): void
    {
        // One source of truth for the breakpoint: `narrow` comes from a
        // media query in JS. A second one in CSS would drift, and the sheet
        // would go fixed while the scroll nudge still thought otherwise.
        $state = (string) file_get_contents(resource_path('js/body-page.js'));
        $this->assertSame(1, substr_count($state, '(max-width: 1023px)'), 'the breakpoint is written down once');
        $this->assertStringContainsString('narrow: window.matchMedia(NARROW).matches', $state);
        $this->assertStringContainsString("x-bind:class=\"{ 'bm-sheet': narrow && sel }\"", $this->render());
    }

    public function test_the_sheet_names_what_is_open_and_offers_a_way_out(): void
    {
        $html = $this->render();

        $this->assertStringContainsString('class="bm-sheet-head"', $html);
        // One heading names what is open, for the eye and for the region
        // it labels, on a phone and beside the figure alike.
        $this->assertStringContainsString('aria-labelledby="bm-panel-name"', $html);
        $this->assertStringContainsString("<h2 id=\"bm-panel-name\" x-text=\"selSystem?.label ?? selZone?.label ?? ''\"", $html);
        $this->assertStringContainsString('aria-label="'.__('Close the detail').'"', $html);
    }

    public function test_the_thumbnail_shows_both_sides_and_marks_the_selection(): void
    {
        $html = $this->render();

        $this->assertStringContainsString('class="bm-mini"', $html);
        $this->assertSame(2, substr_count($html, 'class="bm-mini-fig"'), 'the thumbnail needs front and back');
        $this->assertStringContainsString("'bm-mini-on': sel === 'QUADRICEPS'", $html);
        $this->assertStringContainsString('class="bm-mini-dot"', $html);
    }

    public function test_the_zone_list_stays_put_while_a_detail_is_open(): void
    {
        $html = $this->render();

        // The lists are the navigation between findings. On a phone they are
        // the only way to reach a zone the finger cannot hit, so neither may
        // disappear on the tap that used it.
        $page = HTMLDocument::createFromString($html, LIBXML_NOERROR);
        foreach (['QUADRICEPS', 'ABDUCTORS', 'heart', 'metabolism'] as $key) {
            $row = $page->querySelector("button[x-on\\:click=\"toggle('{$key}', \$event.currentTarget)\"]");
            $this->assertNotNull($row, "{$key} has no row to open it from");
            $this->assertSame("sel === '{$key}' ? 'true' : 'false'", $row->getAttribute('x-bind:aria-pressed'));
            for ($el = $row; $el !== null; $el = $el->parentElement) {
                $this->assertStringNotContainsString('sel', (string) $el->getAttribute('x-show'), "{$key} hides with the selection");
            }
        }
    }

    public function test_the_hint_under_the_map_leads_to_the_zone_list(): void
    {
        $html = $this->render();

        $this->assertStringContainsString('href="#bm-zones"', $html);
        $this->assertStringContainsString('id="bm-zones"', $html);
    }
}
