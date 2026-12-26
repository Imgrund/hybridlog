{{-- ------------------------------------------- free for which session --}}
{{-- The question the figure is opened with, answered per kind of session
     by the zone that holds it back. All bars share one scale and one
     threshold, so the rows past the line are the answer. The order is the
     one of now and stays while the axis moves: a list that reorders under
     a moving hand cannot be followed. --}}
@if ($outlook !== [])
    @php
        $kinds = App\Garmin\SessionOutlook::labels();
        $fresh = App\Garmin\MuscleFreshness::FRESH_FROM;
        $sets = fn (float $sets): string => App\Garmin\NumberFormat::upTo($sets, 1);
        $facts = array_filter([
            isset($highlights['pause']) ? [$highlights['pause']['zone'], __('Longest break'), $highlights['pause']['days'], __('days'), $zones[$highlights['pause']['zone']]['label']] : null,
            isset($highlights['under']) ? [$highlights['under']['zone'], __('Below :sets sets, 7 days', ['sets' => $corridor['low']]), $highlights['under']['zones'], trans_choice('zone|zones', $highlights['under']['zones']), $zones[$highlights['under']['zone']]['label'].' '.$sets($highlights['under']['sets'])] : null,
            isset($highlights['over']) ? [$highlights['over']['zone'], __('Above :sets sets, 7 days', ['sets' => $corridor['high']]), $highlights['over']['zones'], trans_choice('zone|zones', $highlights['over']['zones']), $zones[$highlights['over']['zone']]['label'].' '.$sets($highlights['over']['sets'])] : null,
            isset($highlights['rise']) ? [$highlights['rise']['zone'], __('Load vs last week'), '+'.$highlights['rise']['percent'], '%', $zones[$highlights['rise']['zone']]['label']] : null,
        ]);
    @endphp
    <div class="card insight outlook" x-data="bodyInsights('outlook', @js($moments()))"
         x-bind:style="{ visibility: sel && !narrow ? 'hidden' : 'visible' }" x-on:keydown.escape.window="hold(null)">
        <div class="card-head">
            <h2 class="card-name">{{ __('Muscles ready for') }}</h2>
            @include('partials.body-map.moment')
        </div>

        <ul class="outlook-board" x-effect="paint()" x-on:click="pick($event)"
            x-on:pointerover="point($event)" x-on:pointerleave="group = held"
            x-on:focusin="point($event)" x-on:focusout="group = held">
            @foreach ($outlook as $kind)
                <li>
                    <button type="button" class="outlook-row" aria-pressed="false" data-zones="{{ implode(' ', $kind['zones']) }}"
                            @if ($kind['limit'] === null) data-state="unknown" @elseif ($kind['freeAt'] <= $timeline['now']) data-state="free" @endif
                            style="--f: {{ $kind['freshness'] ?? 0 }}; --c: {{ $kind['limit'] === null ? 'var(--map-neutral)' : $zones[$kind['limit']]['fill'] }}">
                        <i class="outlook-mark" aria-hidden="true"></i>
                        <span class="outlook-name">{{ $kinds[$kind['key']] }}</span>
                        <span class="outlook-when num">{{ match (true) {
                            $kind['limit'] === null => __('no data'),
                            $kind['freeAt'] <= $timeline['now'] => __('ready'),
                            default => __('from :moment', ['moment' => $clock($kind['freeAt'])]),
                        } }}</span>
                        <span class="outlook-bar" aria-hidden="true"></span>
                        <span class="outlook-limit"><span>{{ $kind['limit'] === null ? '' : $zones[$kind['limit']]['label'] }}</span>
                            <b class="num">{{ $kind['limit'] === null ? '–' : $kind['freshness'].' %' }}</b></span>
                    </button>
                </li>
            @endforeach
        </ul>
        <ul class="card-key">
            <li><i class="card-key-line"></i>{{ __('fresh from :percent %', ['percent' => $fresh]) }}</li>
            <li><i class="card-key-load"></i>{{ __('remaining load') }}</li>
        </ul>

        {{-- What stands out, each with the zone it is about. An athlete
             with nothing to point at sees no row, not a sentence. --}}
        @if ($facts !== [])
            <ul class="standout" style="--n: {{ count($facts) }}" x-bind:data-now="at === null ? null : @js(__('as of now'))">
                @foreach ($facts as [$zone, $label, $figure, $unit, $about])
                    <li>
                        <button type="button" x-on:click="toggle('{{ $zone }}', $event.currentTarget)"
                                x-bind:aria-pressed="sel === '{{ $zone }}' ? 'true' : 'false'">
                            <span class="standout-label">{{ $label }}</span>
                            <span class="standout-figure num">{{ $figure }}<small>{{ $unit }}</small></span>
                            <span class="standout-about">{{ $about }}</span>
                        </button>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
@endif
