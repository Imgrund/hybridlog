<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The words on the stage stand in its template and are read by its scripts.
 * A word only one side knows is an error nowhere: the label simply says
 * "ready undefined 23:00", and only on the evening a zone comes free.
 */
class BodyStageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_stage_is_given_exactly_the_words_its_scripts_read(): void
    {
        $html = $this->actingAs(User::factory()->create())->get('/')->getContent();
        $this->assertSame(1, preg_match("/body3d\(JSON\.parse\('(.*?)'\)\)/", $html, $call));
        $given = array_keys(json_decode((string) json_decode('"'.$call[1].'"'), true));

        $scripts = file_get_contents(resource_path('js/body-stage.js')).file_get_contents(resource_path('js/body-axis.js'));
        preg_match_all('/\bwords\.(\w+)/', $scripts, $read);

        $this->assertEqualsCanonicalizing(array_values(array_unique($read[1])), $given);
    }
}
