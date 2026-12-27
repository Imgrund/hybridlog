{{-- The body map inside a chat, see App\Mcp\Resources\BodyMapApp. The stage
     of the dashboard without the page around it: the same state and the
     same styles, drawn by resources/js/chat.js.

     The page is one for everybody. Every reading and every word reaches it
     with the answer of the tool, so nothing here may depend on who asks or
     in which language, and a chat may keep the page for longer than a
     deploy lasts: what the script hands to it keeps its name.

     Expressions stay simple on purpose. They are read rather than run, or a
     chat that forbids eval would show nothing. --}}
@php
    [, , $wide, $tall] = explode(' ', $map->sides['anterior']['figureBox']);
@endphp
<x-mcp::app title="Hybridlog">
    <x-slot:head>
        <meta name="color-scheme" content="light dark">
        <script>
            {{-- Said before anything else has loaded: a chat hands over the
                 answer once the page has introduced itself. --}}
            window.chat = new Promise((ready) => createMcpApp(ready));
            {{-- A map that cannot be drawn takes no room: the answer stands
                 above it in words. --}}
            window.leave = () => {
                document.documentElement.hidden = true;
                window.chat.then((app) => app.resize());
            };
        </script>
        <link rel="stylesheet" href="{{ Vite::asset('resources/css/chat.css') }}" crossorigin onerror="leave()">
        <script type="module" src="{{ Vite::asset('resources/js/chat.js') }}" crossorigin onerror="leave()"></script>
    </x-slot:head>

    <div x-data="map" x-on:keydown.escape.window="sel = null">
        <figure class="stage" data-waiting x-data="figure" x-bind:data-solid="showing" x-bind:data-flat="!solid" x-bind:data-picked="sel">
            <div class="stage-view" x-ref="view">
                <div class="bm-stage" x-ref="stage" role="application" tabindex="0" x-cloak x-show="solid"
                     aria-keyshortcuts="ArrowLeft ArrowRight ArrowUp ArrowDown + - Home Escape" x-bind:aria-label="words.body"
                     x-bind:data-close="closer" x-on:keydown="steer($event)"></div>

                <div class="bm-figures" x-ref="flat" inert x-bind:inert="showing" style="--bm-wide: {{ $wide }}; --bm-tall: {{ $tall }}">
                    @foreach ($map->sides as $side => ['entries' => $entries, 'figureBox' => $viewBox])
                        <svg viewBox="{{ $viewBox }}" class="bm-fig" x-bind:class="{ 'bm-dim': sel !== null }">
                            <defs>
                                <pattern id="nodata-{{ $side }}" width="3.4" height="3.4" patternUnits="userSpaceOnUse" patternTransform="rotate(45)">
                                    <rect width="3.4" height="3.4" fill="var(--map-neutral)" />
                                    <line x1="0" y1="0" x2="0" y2="3.4" stroke="var(--map-hatch)" stroke-width="1.1" />
                                </pattern>
                                <radialGradient id="shade-{{ $side }}" cx="0.34" cy="0.2" r="0.95">
                                    <stop offset="0" stop-color="var(--map-shade-top)" />
                                    <stop offset="0.42" stop-color="var(--map-shade-mid)" />
                                    <stop offset="1" stop-color="var(--map-shade-bottom)" />
                                </radialGradient>
                                <path id="body-{{ $side }}" d="M{{ implode('ZM', array_merge(...array_column($entries, 'polygons'))) }}Z" />
                            </defs>
                            <use class="bm-contour" href="#body-{{ $side }}" aria-hidden="true" />

                            @foreach ($entries as ['zone' => $zone, 'polygons' => $polygons])
                                @if (isset($map->zones[$zone]))
                                    <g class="bm-zone" data-zone="{{ $zone }}" role="button" tabindex="0"
                                       x-bind:class="{ 'bm-selected': sel === '{{ $zone }}' }"
                                       x-on:click="pick('{{ $zone }}')"
                                       x-on:keydown.enter.prevent="pick('{{ $zone }}')" x-on:keydown.space.prevent="pick('{{ $zone }}')">
                                        @foreach ($polygons as $points)
                                            <polygon points="{{ $points }}" fill="var(--zone-{{ $zone }}, var(--map-neutral))" />
                                        @endforeach
                                    </g>
                                @else
                                    <g class="bm-static" aria-hidden="true">
                                        @foreach ($polygons as $points)
                                            <polygon points="{{ $points }}" />
                                        @endforeach
                                    </g>
                                @endif
                            @endforeach

                            <use class="bm-shade" href="#body-{{ $side }}" fill="url(#shade-{{ $side }})" aria-hidden="true" />

                            @foreach ($entries as ['zone' => $zone, 'polygons' => $polygons])
                                @continue(! isset($map->zones[$zone]))
                                <g class="bm-flag" data-zone="{{ $zone }}" aria-hidden="true">
                                    @foreach ($polygons as $points)
                                        <polygon points="{{ $points }}" />
                                    @endforeach
                                </g>
                                @php ['x' => $x, 'y' => $y] = App\View\Components\BodyMap::polygonCentre($polygons); @endphp
                                <g class="bm-symptom" aria-hidden="true" x-cloak x-show="zones.{{ $zone }}.symptom" x-on:click="pick('{{ $zone }}')">
                                    <circle cx="{{ $x }}" cy="{{ $y }}" r="4.6" class="bm-symptom-dot" />
                                    <path d="M{{ $x }},{{ $y - 2.4 }} v3.1 M{{ $x }},{{ $y + 2.2 }} v0.1" class="bm-symptom-mark" />
                                </g>
                            @endforeach
                        </svg>
                    @endforeach
                </div>

                <svg class="tag-lines" x-ref="lines" aria-hidden="true"></svg>
                <template x-for="tag in tags" x-bind:key="tag.key">
                    <button type="button" class="tag" data-off x-bind:data-key="tag.key" x-bind:data-symptom="tag.symptom ? '' : null"
                            x-on:click="pick(tag.key)" x-on:pointerenter="lit = tag.key" x-on:pointerleave="lit = null">
                        <span class="tag-name" x-text="tag.name"></span>
                        <span class="tag-value num" x-text="tag.value"></span>
                        <span class="tag-note num" x-show="tag.note" x-text="tag.note"></span>
                        <span class="tag-symptom" x-show="tag.symptom" x-text="tag.symptom"></span>
                    </button>
                </template>

                <div class="legend" x-ref="legend" x-show="!sel">
                    <p class="key-name" x-text="words.freshness"></p>
                    <div class="key-strip" aria-hidden="true"></div>
                    <div class="key-ticks num">
                        @foreach ([100, 75, 50, 25, 0] as $tick)
                            <span style="left: {{ App\View\Components\BodyMap::tickAt($tick) }}%">{{ $tick }}</span>
                        @endforeach
                    </div>
                    <ul class="legend-marks">
                        <li x-cloak x-show="flagged"><span class="key-swatch key-flag" aria-hidden="true"></span><span x-text="words.spent"></span></li>
                        <li x-cloak x-show="hurting"><span class="key-swatch key-symptom" aria-hidden="true"></span><span x-text="words.symptom"></span></li>
                        <li x-cloak x-show="unknown"><span class="key-swatch key-hatch" aria-hidden="true"></span><span x-text="words.unknown"></span></li>
                    </ul>
                </div>

                {{-- Always there: a screen reader reads out what changes in a
                     status, not a status that appears. --}}
                <div class="picked" role="status">
                    <div x-cloak x-show="sel">
                        <p class="tag-name" x-text="picked.name"></p>
                        <p class="tag-value num" x-text="picked.value"></p>
                        <p class="tag-note" x-text="picked.band"></p>
                        <p class="tag-note num" x-text="picked.free"></p>
                        <p class="tag-note num" x-text="picked.sets"></p>
                        <p class="tag-symptom" x-show="picked.symptom" x-text="picked.symptom"></p>
                    </div>
                </div>

                <div class="corner" x-cloak>
                    <button type="button" class="stage-btn" x-show="sel" x-bind:aria-label="words.close" x-on:click="sel = null">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m7 7 10 10M17 7 7 17" /></svg>
                    </button>
                    <button type="button" class="stage-btn" x-show="expandable && !sel" x-bind:aria-label="words.expand" x-on:click="expand()">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 5h5v5M10 19H5v-5M19 5l-5.5 5.5M5 19l5.5-5.5" /></svg>
                    </button>
                </div>

                <p class="stage-fresh" x-cloak x-show="allFresh && showing && !sel" x-text="words.allFresh"></p>

                <div class="turn" x-cloak x-show="showing">
                    <button type="button" class="stage-btn" x-bind:aria-label="words.left" x-on:click="turn(-1)">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 9.4C5.4 10.2 4.5 11.3 4.5 12.5 4.5 15 7.9 17 12 17s7.5-2 7.5-4.5S16.1 8 12 8M10 5 7 9.4l4.6 2.2" /></svg>
                    </button>
                    <button type="button" class="turn-side" x-bind:data-hint="turned ? null : ''" x-on:click="home()">
                        <span x-text="side"></span>
                        <span class="sr-only" x-text="words.home"></span>
                    </button>
                    <button type="button" class="stage-btn" x-bind:aria-label="words.right" x-on:click="turn(1)">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M17 9.4c1.6.8 2.5 1.9 2.5 3.1C19.5 15 16.1 17 12 17s-7.5-2-7.5-4.5S7.9 8 12 8m2-3 3 4.4-4.6 2.2" /></svg>
                    </button>
                </div>

                <div class="stage-loading" role="progressbar" x-cloak x-show="loading" x-bind:aria-label="words.loading"
                     x-bind:aria-valuenow="percent" aria-valuemin="0" aria-valuemax="100" x-bind:style="{ '--progress': progress }"></div>
            </div>

            <div class="axis" x-bind:data-tense="tense">
                <div class="axis-head" x-cloak>
                    <button type="button" class="stage-btn axis-play" x-on:click="playing ? pause() : play()"
                            x-bind:aria-label="playing ? words.pause : words.play">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path class="axis-icon" x-show="!playing" d="M8.5 5.8v12.4L18.5 12Z" />
                            <path class="axis-icon" x-show="playing" d="M8 6h3v12H8zM13.5 6h3v12h-3z" />
                        </svg>
                    </button>
                    <p class="axis-readout num">
                        <strong x-text="fmtMoment(t)"></strong>
                        <span class="axis-session" x-show="tense !== 'future' && lastSession">
                            <i class="kind" x-bind:data-kind="lastFamily" aria-hidden="true"></i>
                            <span x-text="lastWords"></span>
                        </span>
                        <span class="axis-ahead" x-show="tense === 'future'" x-text="words.ahead"></span>
                    </p>
                    <button type="button" class="axis-now" x-on:click="toNow()" x-bind:disabled="tense === 'now' && !playing" x-text="present"></button>
                </div>

                <div class="axis-track" x-ref="track" role="slider" tabindex="0" x-bind:aria-label="words.moment"
                     x-bind:aria-valuemin="timeline.from" x-bind:aria-valuemax="timeline.to"
                     x-bind:aria-valuenow="t" x-bind:aria-valuetext="spoken"
                     x-on:keydown="stepTime($event)"
                     x-on:pointerdown="scrubStart($event)" x-on:pointermove="scrubMove($event)"
                     x-on:pointerup="scrubEnd($event)" x-on:pointercancel="scrubEnd($event)">
                    <div class="axis-days" aria-hidden="true">
                        <template x-for="day in axis.days" x-bind:key="day.left">
                            <span class="axis-day" x-bind:data-today="day.today" x-bind:data-ahead="day.ahead" x-bind:data-week="day.week"
                                  x-bind:style="{ left: day.left + '%', width: day.width + '%' }"><b><span x-text="day.name[0]"></span><i x-text="day.name[1]"></i></b></span>
                        </template>
                    </div>
                    <div class="axis-ahead-field" aria-hidden="true" x-cloak x-bind:style="{ left: axis.now + '%' }"></div>
                    <svg class="axis-curve" x-ref="curve" viewBox="0 0 1000 100" preserveAspectRatio="none" aria-hidden="true">
                        <path class="axis-curve-fill" x-bind:d="curve.area" />
                        <path class="axis-curve-line" x-bind:d="curve.line" />
                    </svg>
                    <div class="axis-marks" aria-hidden="true">
                        <template x-for="(mark, i) in axis.marks" x-bind:key="i">
                            <span class="axis-mark" x-bind:data-struck="isStruck(mark.id)" x-bind:style="{ left: mark.left + '%', '--rise': mark.rise }">
                                <i class="kind" x-bind:data-kind="mark.family"></i>
                            </span>
                        </template>
                    </div>
                    <div class="axis-present" aria-hidden="true" x-cloak x-bind:style="{ left: axis.now + '%' }"></div>
                    <div class="axis-cursor" aria-hidden="true" x-cloak x-bind:style="{ left: share(t) + '%' }"></div>
                </div>
            </div>
        </figure>
    </div>
</x-mcp::app>
