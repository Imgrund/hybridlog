<?php

declare(strict_types=1);

namespace App\Mcp\Resources;

use App\View\Components\BodyMap;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\AppResource;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Attributes\Uri;
use Laravel\Mcp\Server\Ui\AppMeta;
use Laravel\Mcp\Server\Ui\Csp;

/**
 * The body map as a chat shows it: the figure of the dashboard, turnable,
 * with two weeks of training under it, drawn in the answer itself.
 *
 * The page is the same for everybody and says nothing about anybody. A chat
 * may load it ahead of a call and keep it, so what it draws comes with the
 * answer of the tool and only there, see data().
 */
#[Uri('ui://hybridlog/body-map')]
#[Name('body-map')]
#[Title('Body map')]
#[Description('The body the muscle map is drawn on, turnable, with the last two weeks of training under it.')]
class BodyMapApp extends AppResource
{
    /**
     * Under this name the answer of a tool carries what the page draws. It
     * is metadata: the page reads it, the model never does.
     *
     * A chat keeps answers for as long as the conversation, and an old one
     * meets the script of today. Once what data() returns has another shape
     * it needs another name: the page finds nothing under it and asks again.
     */
    public const META = 'hybridlog/body-map';

    /**
     * A chat frames the page on an address of its own and lets it load only
     * from the ones named here: this installation, and the place the chat's
     * own typeface comes from.
     */
    public function appMeta(): AppMeta
    {
        $here = Str::match('~^https?://[^/]+~', Vite::asset('resources/js/chat.js'));

        return AppMeta::make()
            ->csp(Csp::make()->connectDomains([$here])->resourceDomains([$here, 'https://assets.claude.ai']))
            // The package would name the address of the frame, hashed from
            // this server's own. Behind a proxy that is not the one the chat
            // knows, and it would show an error instead of the page. Left
            // out, the chat picks the address itself.
            ->withoutDomain()
            ->prefersBorder(false);
    }

    public function handle(): Response
    {
        return Response::view('mcp.body-map', ['map' => new BodyMap]);
    }

    /**
     * What the page draws, in the language the app is speaking: the state
     * the dashboard builds its own map from, the axis and every word.
     *
     * @param  array<string, mixed>  $freshness  a reading of App\Garmin\MuscleFreshness
     * @param  array<string, array<string, mixed>>  $symptoms  by zone, as far as the chat may read them
     * @return array{map: array<string, mixed>, axis: array<string, mixed>, stage: array<string, mixed>, words: array<string, mixed>}
     */
    public static function data(array $freshness, array $symptoms): array
    {
        $map = new BodyMap(
            freshness: $freshness['zones'],
            volumeCeiling: $freshness['volumeCeiling'],
            symptoms: $symptoms,
            timeline: $freshness['timeline'],
        );

        return [
            'map' => $map->state(),
            'axis' => $map->axis(),
            'stage' => $map->stageWords(),
            'words' => [
                'freshness' => __('Freshness in %'),
                'spent' => __('barely recovered'),
                'symptom' => __('Symptom'),
                'unknown' => __('no set data'),
                'allFresh' => __('All fresh'),
                'weekSets' => [__('1 set in 7 days'), __(':sets sets in 7 days')],
                'close' => __('Close the detail'),
                'expand' => __('Enlarge'),
                'body' => __('Rotatable body'),
                'loading' => __('3D body, loading'),
                'left' => __('Turn left'),
                'right' => __('Turn right'),
                'home' => __('Reset the view'),
                'play' => __('Play the last two weeks'),
                'pause' => __('Pause'),
                'now' => __('Now'),
                'ahead' => __('Without further training'),
                'moment' => __('Moment on the body map'),
            ],
        ];
    }
}
