{{-- -------------------------------------------------- the zone ledger --}}
{{-- One row per zone, one column per day of the time axis. A session
     swells the row it loaded and the swelling runs out at that muscle's
     own speed, so what each zone went through and what is still in it
     are one picture. It is the way between the zones as well, which is
     why it stays where it is while a detail is open.

     The cells never change: a day is over. What follows the axis is the
     playhead and the figures beside the matrix. --}}
@php
    $moment = $timeline['now'] ?? 0;
    $days = $timeline['days'] ?? [];
    $today = App\Garmin\MuscleTimeline::PAST_DAYS;
    $families = App\Garmin\Stimulus::familyLabels();
    $played = array_unique(array_merge([], ...array_map(fn (array $day): array => array_column($day, 'family'), $sessionDays)));
@endphp
<div class="card insight" id="bm-zones">
    <div class="card-head">
        <h2 class="card-name" id="bm-zones-name">{{ __('Muscle zones') }}</h2>
        @if ($ledger === [])
            <p class="card-figure">{{ __('no data') }}</p>
        @else
            @include('partials.body-map.moment')
        @endif
    </div>

    @if ($ledger === [])
        {{-- Sixteen hatched rows would say "unknown" sixteen times. What an
             empty account is owed instead is where the numbers come from. --}}
        <ul class="zone-names">
            @foreach ($unknown as $z)
                <li>
                    <button type="button" x-on:click="toggle('{{ $z }}', $event.currentTarget)"
                            x-bind:aria-pressed="sel === '{{ $z }}' ? 'true' : 'false'">
                        <i class="bm-swatch" data-unknown aria-hidden="true"></i>{{ $zones[$z]['label'] }}
                    </button>
                </li>
            @endforeach
        </ul>
        <dl class="facts">
            <div>
                <dt>{{ __('Measured from') }}</dt>
                <dd>{{ __('strength sets') }}</dd>
                <dd>{{ __('with the matching exercise picked') }}</dd>
            </div>
            <div>
                <dt>{{ __('Estimated from') }}</dt>
                <dd>{{ __('runs and circuits') }}</dd>
                <dd>{{ __('by their training load') }}</dd>
            </div>
        </dl>
    @else
        <div class="ledger" x-data="bodyInsights('ledger', @js($moments()))"
             x-effect="paint()" x-on:keydown="walk($event)" x-on:click="pick($event)"
             x-on:pointerover="point($event)" x-on:pointerleave="lit = null"
             x-on:focusin="point($event)" x-on:focusout="lit = null"
             style="--days: {{ count($days) }}">
            <table class="ledger-table" role="grid" aria-labelledby="bm-zones-name" x-effect="mark()">
                <colgroup>
                    <col class="ledger-col-name">
                    @foreach ($days as $day)
                        <col>
                    @endforeach
                    <col class="ledger-col-fresh">
                    <col class="ledger-col-sets">
                    <col class="ledger-col-free">
                </colgroup>
                <thead>
                    <tr>
                        <th scope="col"><span class="sr-only">{{ __('Zone') }}</span></th>
                        @foreach ($days as $i => $day)
                            @php
                                $monday = date('N', $day) === '1';
                                [$weekday, $date] = explode(' ', $dayName($day), 2);
                            @endphp
                            <th scope="col" @class(['ledger-week' => $monday]) @if ($i === $today) aria-current="date" @endif>
                                @if ($monday && $i <= $today)
                                    <span class="ledger-date num" @if (3 * $i >= 2 * count($days)) data-late @endif><span>{{ $weekday }} </span>{{ $date }}</span>
                                @else
                                    <span class="sr-only">{{ $dayName($day) }}</span>
                                @endif
                            </th>
                        @endforeach
                        <th scope="col" class="ledger-fresh">{{ __('% fresh') }}</th>
                        <th scope="col" class="ledger-sets">{{ __('Sets, 7 days') }}</th>
                        <th scope="col" class="ledger-free">{{ __('Ready from') }}</th>
                    </tr>
                </thead>
                <tbody>
                    {{-- What was done, over what it did. --}}
                    <tr class="ledger-lane">
                        <th scope="row">{{ __('Sessions') }}</th>
                        @foreach ($days as $i => $day)
                            <td data-day="{{ $i }}" tabindex="{{ $i === $today ? 0 : -1 }}" @class(['ledger-week' => date('N', $day) === '1'])>
                                @foreach ($sessionDays[$i] as $session)
                                    <i class="kind" data-kind="{{ $session['family'] }}"></i>
                                @endforeach
                                <span class="sr-only">{{ implode(', ', array_column($sessionDays[$i], 'kind')) ?: '–' }}</span>
                            </td>
                        @endforeach
                        <td></td>
                        <td class="ledger-sets"></td>
                        <td class="ledger-free"></td>
                    </tr>
                    @foreach ($ledger as $z => $trace)
                        @php
                            $zd = $zones[$z];
                            $sets = $zd['windows'][7]['sets'];
                        @endphp
                        <tr data-zone="{{ $z }}">
                            <th scope="row">
                                <button type="button" tabindex="-1" aria-pressed="false" aria-describedby="bm-z-{{ $z }}">
                                    {{ $zd['label'] }}
                                    @if ($zd['symptom'])
                                        <i class="ledger-symptom" title="{{ $zd['symptom']['symptom'] }}">!</i>
                                    @endif
                                </button>
                            </th>
                            @foreach ($trace as $i => $cell)
                                <td data-day="{{ $i }}" tabindex="-1" style="--c: {{ $cell['fill'] }}; --h: {{ $cell['height'] }}"
                                    @class([
                                        'ledger-week' => date('N', $days[$i]) === '1',
                                        'ledger-hit' => $cell['sessions'] !== [],
                                        'ledger-ahead' => $i > $today,
                                    ])><span class="sr-only">{{ implode(', ', [__(':percent % fresh', ['percent' => (int) round(100 - $cell['load'])]), ...array_unique($cell['sessions'])]) }}</span></td>
                            @endforeach
                            <td class="ledger-fresh num" id="bm-z-{{ $z }}"><b>{{ $zd['freshness'] }}</b><span class="sr-only"> {{ __('% fresh') }}</span></td>
                            <td class="ledger-sets num">
                                <span class="bullet" style="--v: {{ round(min(1, $sets / App\View\Components\BodyMap::SETS_SCALE), 3) }}" aria-hidden="true"></span>
                                <b>{{ App\Garmin\NumberFormat::upTo($sets, 1) }}</b>
                            </td>
                            <td class="ledger-free num" @if ($zd['freeAt'] <= $moment) data-free @endif>{{ $clock($zd['freeAt']) }}</td>
                        </tr>
                    @endforeach
                    {{-- Unknown is not a smaller load: these close the list
                         whatever is above them, and never read as fresh. --}}
                    @foreach ($unknown as $z)
                        <tr data-zone="{{ $z }}" class="ledger-unknown">
                            <th scope="row">
                                <button type="button" tabindex="-1" aria-pressed="false" aria-describedby="bm-z-{{ $z }}">{{ $zones[$z]['label'] }}</button>
                            </th>
                            <td colspan="{{ count($days) }}" class="ledger-none" id="bm-z-{{ $z }}"><span>{{ __('no data') }}</span></td>
                            <td class="ledger-fresh">–</td>
                            <td class="ledger-sets">–</td>
                            <td class="ledger-free">–</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            {{-- What a step moves is kept off the table: it would be inherited
                 by every cell, and every cell would be styled again. --}}
            <div class="ledger-axis" aria-hidden="true"
                 style="--day: {{ $today }}; --x: {{ round(($today + ($moment - $days[$today]) / ($days[$today + 1] - $days[$today])) / count($days), 4) }}">
                <div class="ledger-day"></div>
                <div class="ledger-play"></div>
                <span class="ledger-flag num">{{ __('Now') }}</span>
            </div>
        </div>

        <ul class="card-key">
            @foreach (array_intersect_key($families, array_flip($played)) as $family => $word)
                <li><i class="kind" data-kind="{{ $family }}"></i>{{ $word }}</li>
            @endforeach
            <li><i class="card-key-ahead"></i>{{ __('Projection') }}</li>
        </ul>
    @endif
</div>

@include('partials.body-map.balance')
