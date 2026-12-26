{{-- ------------------------------------------------- training calendar --}}
{{-- A quarter at a glance, one shape per session: its form is the kind, its
     size and colour are the load. The list above names whatever day is looked
     at, so no session has to be opened to be read. Weeks run from left to
     right like time does in every other card. --}}
@php
    use App\Garmin\NumberFormat;
    use App\View\Dashboard\LoadArea;

    $calendar = $area['calendar'];
    $names = $area['cursor']['names'];
    $recent = array_intersect_key($calendar['sessions'], array_flip(range(0, $calendar['weeks'][0]['back'][0])));
    $peak = max([1, ...array_map(fn (array $day): int => max([0, ...array_column($day, 'load')]), $recent)]);
    // More than fits a phone beside three figures.
    $long = max([0, ...array_map(mb_strlen(...), array_column(array_merge(...$calendar['sessions']), 'label'))]) > 21;
    $busiest = max([1, ...array_column($calendar['weeks'], 'load')]);
    $weekdays = $calendar['weekdays'];
    $first = count($names) - 1;
@endphp
<section class="card insight" data-card="calendar" aria-labelledby="load-calendar">
    <div class="card-head">
        <h2 class="card-name" id="load-calendar">{{ __('Training calendar') }}</h2>
        @include('partials.load.moment')
    </div>

    <div class="day-list" @if ($long) data-long @endif style="--rows: {{ $calendar['crowd'] }}">
        <p class="num" data-at="name">{{ $names[0] }}</p>
        <ul class="num" data-at="sessions">
            @forelse ($calendar['sessions'][0] ?? [] as $session)
                <li><i class="kind" data-kind="{{ $session['family'] }}"></i><span>{{ $session['label'] }}</span>
                    <span>{{ __('Load') }} <b>{{ NumberFormat::reading($session['load']) }}</b></span><span>{{ $session['minutes'] === null ? '' : $session['minutes'].' min' }}</span><span>{{ $session['pulse'] === null ? '' : $session['pulse'].' bpm' }}</span></li>
            @empty
                <li><span>{{ __('no session') }}</span></li>
            @endforelse
        </ul>
    </div>

    <table class="cal num" role="grid" aria-labelledby="load-calendar" @if ($busiest >= 1000) data-heavy @endif style="--weeks: {{ count($calendar['weeks']) }}">
        <thead>
            <tr>
                <td></td>
                @foreach ($calendar['weeks'] as $week)
                    <th scope="col"><span aria-hidden="true">{{ $week['month'] }}</span><span class="sr-only">{{ __('Week :week', ['week' => $week['number']]) }}</span></th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($weekdays as $d => $weekday)
                <tr>
                    <th scope="row"><span aria-hidden="true">{{ mb_substr($weekday, 0, 1) }}</span><span class="sr-only">{{ $weekday }}</span></th>
                    @foreach ($calendar['weeks'] as $week)
                        @php $back = $week['back'][$d]; $day = $calendar['sessions'][$back] ?? []; @endphp
                        @if ($back < 0 || $back > $first)
                            <td aria-hidden="true"></td>
                        @else
                            <td tabindex="{{ $back === 0 ? 0 : -1 }}" data-ago="{{ $back }}" @if ($back === 0) data-lit aria-current="date" @endif
                                @if ($back >= $area['days']) data-outside @endif
                                aria-label="{{ $names[$back] }}: {{ $day === [] ? __('no session') : implode(', ', array_map(fn (array $s): string => trim($s['label'].' '.$s['load']), $day)) }}">
                                @forelse (array_slice($day, 0, 3) as $session)
                                    <i class="kind" data-kind="{{ $session['family'] }}" style="--v: {{ round(($session['load'] ?? 0) / $peak, 3) }}"></i>
                                @empty
                                    <i class="rest"></i>
                                @endforelse
                            </td>
                        @endif
                    @endforeach
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <th scope="row"><span aria-hidden="true">Σ</span><span class="sr-only">{{ __('Load of the week') }}</span></th>
                @foreach ($calendar['weeks'] as $week)
                    @if ($week['back'][6] > $first)
                        <td></td>
                    @else
                        <td @if ($loop->last) data-running @endif data-week="{{ $loop->remaining }}">@if ($week['load'] > 0)<i style="--v: {{ round($week['load'] / $busiest, 3) }}" aria-hidden="true"></i>@endif{{ $week['load'] }}</td>
                    @endif
                @endforeach
            </tr>
        </tfoot>
    </table>

    <ul class="card-key">
        @foreach (App\Garmin\Stimulus::familyLabels() as $family => $label)
            @if (array_filter($recent, fn (array $day): bool => in_array($family, array_column($day, 'family'), true)) !== [])
                <li><i class="kind" data-kind="{{ $family }}"></i>{{ $label }}</li>
            @endif
        @endforeach
        @if ($calendar['weeks'][0]['back'][0] > $first)
            <li>{{ __('Recorded since :day', ['day' => $names[$first]]) }}</li>
        @endif
        <li class="card-key-size">{{ __('Load') }}
            @foreach ([0.15, 0.5, 1] as $v)
                <i class="kind" data-kind="endurance" style="--v: {{ $v }}"></i>{{ NumberFormat::format($peak * $v) }}
            @endforeach
        </li>
    </ul>
</section>
