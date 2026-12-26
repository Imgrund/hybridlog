{{-- The stage: the figure, what is written beside it, and the time axis
     under it. The flat map is what the server draws and what always works;
     the solid is a second rendering of the same state that takes its place
     once it is loaded (resources/js/body-stage.js). The zone list further
     down says everything either of them shows, so the canvas is decoration
     to a screen reader and every gesture on it has a button. --}}
@php
    $stageWords = [
        'sides' => [__('Front view'), __('Right side'), __('Back view'), __('Left side')],
        'free' => __('ready :day :hour:00'),
        // What is counted in a window, for one of it and for more.
        'sets' => [__('1 set'), __(':sets sets')],
        'days' => [__('1 day'), __(':days days')],
        'onDays' => [__('on one day'), __('on :days days')],
        'loaded' => __('with load'),
        'minutes' => __(':minutes min'),
        'zone' => __(':zone: :band, :percent % fresh'),
    ];
@endphp
<figure class="stage" x-data="body3d(@js($stageWords))"
        x-bind:data-solid="showing" x-bind:data-picked="selZone ? '' : null">
    <figcaption class="sr-only">{{ __('Muscle load') }}</figcaption>
    <a class="stage-skip" href="#bm-zones">{{ __('To the muscle zones') }}</a>

    <div class="stage-bar">
        <div class="seg" role="group" aria-label="{{ __('Reading of the map') }}">
            @foreach ($lenses as $lens)
                <button type="button" class="seg-btn" title="{{ $lens['desc'] }}"
                        x-bind:aria-pressed="String(lens) === '{{ $lens['key'] }}' ? 'true' : 'false'"
                        x-on:click="lens = @js(is_numeric($lens['key']) ? (int) $lens['key'] : $lens['key'])">{{ $lens['name'] }}</button>
            @endforeach
        </div>

        {{-- Only there when this browser can draw it: a control that appears
             and then turns out not to work is worse than none. --}}
        <div class="seg" role="group" aria-label="{{ __('View') }}" x-cloak x-show="offered">
            <button type="button" class="seg-btn" x-bind:aria-pressed="solid ? 'true' : 'false'"
                    x-on:click="choose(true)">{{ __('3D') }}</button>
            <button type="button" class="seg-btn" x-bind:aria-pressed="solid ? 'false' : 'true'"
                    x-on:click="choose(false)">{{ __('2D') }}</button>
        </div>
    </div>

    <div class="stage-view" x-ref="view">
        {{-- The beat rides in on the element rather than through the
             component, the same way the tile heart carries it, so the viewer
             needs nothing from Alpine to know the pulse. Absent both
             attributes, the heart in there is still. --}}
        <div class="bm-stage" x-ref="stage" role="application" tabindex="0"
             aria-label="{{ __('Rotatable body') }}" aria-keyshortcuts="ArrowLeft ArrowRight + - Home Escape"
             x-cloak x-show="solid" x-bind:data-close="closer" x-on:keydown="steer($event)"
             @if ($beat) data-beat-interval="{{ $beat->interval }}" data-beat-sway="{{ $beat->sway }}" @endif></div>

        {{-- Both boxes are equally tall in figure units, so one height for
             both is one scale for both. Only the anterior is wider: it
             carries the caption pills. --}}
        <div class="bm-figures" x-ref="flat" x-bind:inert="showing"
             style="--bm-ant: {{ $sides['anterior']['unitWidth'] }}; --bm-post: {{ $sides['posterior']['unitWidth'] }}; --bm-tall: {{ explode(' ', $sides['anterior']['viewBox'])[3] }}">
        @foreach (['anterior', 'posterior'] as $side)
        <div>
            <svg viewBox="{{ $sides[$side]['viewBox'] }}" class="bm-fig" role="group"
                 x-bind:class="{ 'bm-dim': sel !== null }"
                 aria-label="{{ $side === 'anterior' ? __('Body map, front, with findings') : __('Body map, back: muscle load') }}">
                <defs>
                    {{-- hatch = zone without any load history; patterns and
                         gradients are referenced by id, so each figure
                         carries its own copy --}}
                    <pattern id="bm-nodata-{{ $side }}" width="3.4" height="3.4"
                             patternUnits="userSpaceOnUse" patternTransform="rotate(45)">
                        <rect width="3.4" height="3.4" fill="var(--map-neutral)" />
                        <line x1="0" y1="0" x2="0" y2="3.4" stroke="var(--map-hatch)" stroke-width="1.1" />
                    </pattern>

                    {{-- Depth without a second colour scale: one light
                         source over the whole figure, clipped to the
                         silhouette and blended over whatever fill the
                         zone carries. Per-zone gradients would each have
                         to know their zone's colour; this one does not,
                         so it survives every lens and both themes.
                         Radial rather than vertical: a top-down ramp
                         lights the head and shades the feet, a light
                         placed off the shoulder gives the body volume. --}}
                    <radialGradient id="bm-shade-{{ $side }}" cx="0.34" cy="0.2" r="0.95">
                        <stop offset="0" stop-color="var(--map-shade-top)" />
                        <stop offset="0.42" stop-color="var(--map-shade-mid)" />
                        <stop offset="1" stop-color="var(--map-shade-bottom)" />
                    </radialGradient>
                    <path id="bm-body-{{ $side }}" d="M{{ implode('ZM', array_merge(...array_column($sides[$side]['entries'], 'polygons'))) }}Z" />
                    <clipPath id="bm-clip-{{ $side }}"><use href="#bm-body-{{ $side }}" /></clipPath>
                </defs>
                @php $nodataFill = "url(#bm-nodata-{$side})"; @endphp

                {{-- What tells a rested body from the ground it stands on. --}}
                <use class="bm-contour" href="#bm-body-{{ $side }}" aria-hidden="true" />

                @foreach ($sides[$side]['entries'] as $entry)
                    @php
                        $zone = $entry['zone'];
                        $zd = $zones[$zone] ?? null;
                    @endphp
                    @if ($zd && $zd['hasData'])
                        <g class="bm-zone" data-zone="{{ $zone }}"
                           role="button" tabindex="0"
                           aria-label="{{ __(':zone: :band, :percent % fresh', ['zone' => $zd['label'], 'band' => $zd['bandLabel'], 'percent' => $zd['freshness']]) }}"
                           x-bind:aria-pressed="sel === '{{ $zone }}' ? 'true' : 'false'"
                           x-bind:class="{ 'bm-selected': sel === '{{ $zone }}', 'bm-lit': lit === '{{ $zone }}' }"
                           x-on:click="toggle('{{ $zone }}', $event.currentTarget)"
                           x-on:keydown.enter.prevent="toggle('{{ $zone }}', $event.currentTarget)"
                           x-on:keydown.space.prevent="toggle('{{ $zone }}', $event.currentTarget)"
                           x-on:pointerenter="lit = '{{ $zone }}'" x-on:pointerleave="lit = null"
                           x-on:focus="lit = '{{ $zone }}'" x-on:blur="lit = null">
                            @foreach ($entry['polygons'] as $poly)
                                <polygon points="{{ $poly }}" fill="var(--zone-{{ $zone }}, {{ $zd['fill'] }})" />
                            @endforeach
                        </g>
                    @elseif ($zd)
                        {{-- no history: not a control (no focus, no hover),
                             a pointer tap still opens the honest explanation --}}
                        <g class="bm-zone-nodata" data-zone="{{ $zone }}" aria-hidden="true"
                           x-bind:class="{ 'bm-selected': sel === '{{ $zone }}', 'bm-lit': lit === '{{ $zone }}' }"
                           x-on:click="toggle('{{ $zone }}', $event.currentTarget)">
                            @foreach ($entry['polygons'] as $poly)
                                <polygon points="{{ $poly }}" fill="{{ $nodataFill }}" />
                            @endforeach
                        </g>
                    @else
                        <g class="bm-static" aria-hidden="true">
                            @foreach ($entry['polygons'] as $poly)
                                <polygon points="{{ $poly }}" />
                            @endforeach
                        </g>
                    @endif
                @endforeach

                {{-- The light, over the fills and under everything that
                     carries meaning. Pointer-transparent, so it never
                     eats a tap meant for a zone. --}}
                <rect class="bm-shade" clip-path="url(#bm-clip-{{ $side }})"
                      fill="url(#bm-shade-{{ $side }})" aria-hidden="true"
                      x="{{ $fig['x'] - 20 }}" y="{{ $fig['y'] - 20 }}"
                      width="{{ $fig['w'] + 40 }}" height="{{ $fig['h'] + 40 }}" />

                {{-- Second channel, drawn over the shading so it survives
                     it: an outline on the zones that are barely recovered
                     at the moment on screen. Never a second fill colour,
                     because the ramp is the one carrier of "how much
                     load". --}}
                @foreach ($sides[$side]['entries'] as $entry)
                    @php
                        $zone = $entry['zone'];
                        $zd = $zones[$zone] ?? null;
                    @endphp
                    @if ($zd && $zd['hasData'])
                        <g class="bm-flag" data-zone="{{ $zone }}" @if ($zd['flagged']) data-spent @endif aria-hidden="true">
                            @foreach ($entry['polygons'] as $poly)
                                <polygon points="{{ $poly }}" />
                            @endforeach
                        </g>
                    @endif
                @endforeach

                {{-- Reported complaints, as their own mark rather than a
                     tint: a symptom is what the athlete felt, the fill is
                     what the model computed, and merging the two would
                     make neither readable. --}}
                @foreach ($sides[$side]['entries'] as $entry)
                    @php
                        $zone = $entry['zone'];
                        $sym = $zones[$zone]['symptom'] ?? null;
                    @endphp
                    @if ($sym)
                        @php
                            $c = App\View\Components\BodyMap::polygonCentre($entry['polygons']);
                        @endphp
                        <g class="bm-symptom" data-severity="{{ $sym['severity'] ?? 1 }}"
                           x-on:click="toggle('{{ $zone }}', $event.currentTarget)">
                            <circle cx="{{ $c['x'] }}" cy="{{ $c['y'] }}" r="4.6" class="bm-symptom-dot" />
                            <path d="M{{ $c['x'] }},{{ $c['y'] - 2.4 }} v3.1 M{{ $c['x'] }},{{ $c['y'] + 2.2 }} v0.1"
                                  class="bm-symptom-mark" />
                            <title>{{ $sym['symptom'] }}</title>
                        </g>
                    @endif
                @endforeach

                @if ($side === 'anterior')
                    {{-- finding markers with pill captions --}}
                    @foreach ($findings as $key => $f)
                        @if (isset($systems[$key]))
                            @php
                                $sys = $systems[$key];
                                $statusWord = $statusLabels[$sys['status']];
                                $cx = $fig['x'] + $f['fx'] * $fig['w'];
                                $cy = $fig['y'] + $f['fy'] * $fig['h'];
                                $capY = $cy + $f['capdy'];
                                $right = $f['side'] === 'right';
                                $pillW = $captionWidth($f['name'], $statusWord);
                                $pillH = 17.5;
                                $pillX = $captionX($f, $pillW);
                                $textX = $pillX + 5;
                                $anchorX = $right ? $pillX : $pillX + $pillW;
                                $kneeX = $right ? $cx + 8 : $cx - 8;
                            @endphp
                            <g class="bm-marker"
                               role="button" tabindex="0"
                               aria-label="{{ $sys['label'] }}: {{ $statusWord }}"
                               x-bind:aria-pressed="sel === '{{ $key }}' ? 'true' : 'false'"
                               x-bind:class="{ 'bm-selected': sel === '{{ $key }}' }"
                               x-on:click="toggle('{{ $key }}', $event.currentTarget)"
                               x-on:keydown.enter.prevent="toggle('{{ $key }}', $event.currentTarget)"
                               x-on:keydown.space.prevent="toggle('{{ $key }}', $event.currentTarget)">
                                <g class="bm-pill-group">
                                    <polyline class="bm-leader"
                                        points="{{ $cx }},{{ $cy }} {{ $kneeX }},{{ $capY }} {{ $anchorX }},{{ $capY }}" />
                                    <rect class="bm-pill-bg" x="{{ $pillX }}" y="{{ $capY - $pillH / 2 }}"
                                          width="{{ $pillW }}" height="{{ $pillH }}" rx="4.5" />
                                    <text class="bm-cap-name" x="{{ $textX }}" y="{{ $capY - 1.6 }}">{{ $f['name'] }}</text>
                                    <text class="bm-cap-status" x="{{ $textX }}" y="{{ $capY + 5.4 }}"
                                          style="fill: var(--status-{{ $sys['status'] }}-ink)">{{ $statusWord }}</text>
                                </g>
                                {{-- keyboard focus rides on the dot, the one part
                                     that survives the narrow layout where the
                                     pill is hidden --}}
                                <circle class="bm-focus-ring" cx="{{ $cx }}" cy="{{ $cy }}" r="8.2" />
                                <circle class="dot" cx="{{ $cx }}" cy="{{ $cy }}" r="4.4"
                                        style="stroke: var(--status-{{ $sys['status'] }}-ink)" />
                                <circle cx="{{ $cx }}" cy="{{ $cy }}" r="1.9"
                                        style="fill: var(--status-{{ $sys['status'] }}-ink)" />
                                <title>{{ $sys['label'] }}: {{ $statusWord }}</title>
                            </g>
                        @endif
                    @endforeach
                @endif
            </svg>
        </div>
        @endforeach
        </div>

        <svg class="tag-lines" x-ref="lines" aria-hidden="true"></svg>
        <template x-for="tag in tags" x-bind:key="tag.key">
            <button type="button" class="tag" x-bind:data-key="tag.key" x-bind:data-symptom="tag.symptom ? '' : null"
                    x-on:click="pick(tag.key)"
                    x-on:pointerenter="lit = tag.key" x-on:pointerleave="lit = null">
                <span class="tag-name" x-text="tag.name"></span>
                <span class="tag-value num" x-text="tag.value"></span>
                <span class="tag-note num" x-show="tag.note" x-text="tag.note"></span>
                <span class="tag-symptom" x-show="tag.symptom" x-text="tag.symptom"></span>
            </button>
        </template>
        <p class="stage-fresh" x-cloak x-show="allFresh && showing && !sel">{{ __('All fresh') }}</p>

        {{-- What the colours and the marks mean, at the figure they are on.
             The ticks sit on the curve the fills are bucketed by, so they
             bunch to the right: most of the strip covers the loads that
             actually occur. --}}
        @php
            $tickAt = function (int $freshness): float {
                $load = 100 - $freshness;
                $neutral = 100 / 11;

                return round($load < 5
                    ? $load / 5 * $neutral
                    : $neutral + App\View\Components\BodyMap::rampCurve($load) * (100 - $neutral), 2);
            };
        @endphp
        <div class="key" x-show="!sel || !narrow">
            <p class="key-name" x-text="lens === 'freshness' ? @js(__('Freshness in %')) : @js(__('Load in the window'))">{{ __('Freshness in %') }}</p>
            <div class="key-strip" aria-hidden="true"></div>
            <div class="key-ticks num" x-show="lens === 'freshness'">
                @foreach ([100, 75, 50, 25, 0] as $tick)
                    <span style="left: {{ $tickAt($tick) }}%">{{ $tick }}</span>
                @endforeach
            </div>
            <div class="key-ends" x-cloak x-show="lens !== 'freshness'">
                <span>{{ __('none') }}</span><span>{{ __('most') }}</span>
            </div>
        </div>
        <ul class="key-marks" x-show="!sel || !narrow">
            <li x-show="flagged" x-cloak><span class="key-swatch key-flag" aria-hidden="true"></span>{{ __('barely recovered') }}</li>
            @if (array_filter(array_column($zones, 'symptom')) !== [])
                <li><span class="key-swatch key-symptom" aria-hidden="true"></span>{{ __('Symptom') }}</li>
            @endif
            @if ($unknown !== [])
                <li><span class="key-swatch key-hatch" aria-hidden="true"></span>{{ __('no set data') }}</li>
            @endif
        </ul>

        <div class="turn" x-cloak x-show="showing">
            <button type="button" class="stage-btn" aria-label="{{ __('Turn left') }}" x-on:click="turn(-1)">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 9.4C5.4 10.2 4.5 11.3 4.5 12.5 4.5 15 7.9 17 12 17s7.5-2 7.5-4.5S16.1 8 12 8M10 5 7 9.4l4.6 2.2" /></svg>
            </button>
            <button type="button" class="stage-btn" aria-label="{{ __('Zoom out') }}" x-on:click="zoom(1 / 1.5)" x-bind:disabled="!closer">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 12h12" /></svg>
            </button>
            <button type="button" class="turn-side" x-bind:data-hint="turned ? null : ''" x-on:click="home()">
                <span x-text="side">{{ __('Front view') }}</span>
                <span class="sr-only">{{ __('Reset the view') }}</span>
            </button>
            <button type="button" class="stage-btn" aria-label="{{ __('Zoom in') }}" x-on:click="zoom(1.5)" x-bind:disabled="closest">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 12h12M12 6v12" /></svg>
            </button>
            <button type="button" class="stage-btn" aria-label="{{ __('Turn right') }}" x-on:click="turn(1)">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M17 9.4c1.6.8 2.5 1.9 2.5 3.1C19.5 15 16.1 17 12 17s-7.5-2-7.5-4.5S7.9 8 12 8m2-3 3 4.4-4.6 2.2" /></svg>
            </button>
        </div>

        <div class="stage-loading" role="progressbar" aria-label="{{ __('3D body, loading') }}" x-cloak x-show="loading"
             x-bind:aria-valuenow="Math.round(progress * 100)" aria-valuemin="0" aria-valuemax="100"
             x-bind:style="{ '--progress': progress }"></div>
    </div>

    @if ($timeline !== null)
        @include('partials.body-map.timeline')
    @endif
</figure>
