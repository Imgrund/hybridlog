{{-- --------------------------------------------- training effect --}}
{{-- Which step each session reached in each system. A scatter piles its
     points up where most training belongs; counted out on the six steps
     Firstbeat names, the pile is the answer. --}}
@php
    use App\Garmin\NumberFormat;

    $effect = $area['effect'];
    $words = [__('no effect'), __('minor'), __('maintaining'), __('improving'), __('highly improving'), __('overreaching')];
    $sessions = $effect['sessions'];
    // The marks shrink with the crowd, so a year takes the room of a quarter.
    $crowd = max(array_map(count(...), [...$effect['aerobic'], ...$effect['anaerobic']]));
    [$mark, $gap] = match (true) {
        $crowd <= 85 => [7, 2],
        $crowd <= 140 => [5, 2],
        $crowd <= 275 => [4, 1],
        default => [3, 1],
    };
@endphp
<section class="card insight" data-card="effect" aria-labelledby="load-effect">
    <div class="card-head">
        <h2 class="card-name" id="load-effect">{{ __('Training effect per session') }}</h2>
        <p class="card-figure num">{{ trans_choice(':count session|:count sessions', count($sessions), ['count' => count($sessions)]) }}</p>
    </div>
    @if ($sessions === [])
        <p class="blank">{{ __('No session with a training effect in this window') }}</p>
    @else
        <table class="effect num" style="--mark: {{ $mark }}px; --gap: {{ $gap }}px">
            <thead>
                <tr><th scope="col"><span class="sr-only">{{ __('Step') }}</span></th><th scope="col">{{ __('aerobic') }}</th><th scope="col">{{ __('anaerobic') }}</th></tr>
            </thead>
            <tbody>
                @foreach (array_reverse($words, true) as $step => $word)
                    <tr>
                        <th scope="row"><b>{{ $step }}</b> {{ $word }}</th>
                        @foreach (['aerobic', 'anaerobic'] as $system)
                            <td><b>{{ count($effect[$system][$step]) ?: '' }}</b><span aria-hidden="true">@foreach ($effect[$system][$step] as $s)<i class="kind" data-kind="{{ $sessions[$s]['family'] }}" data-session="{{ $sessions[$s]['back'] }}" @if ($sessions[$s]['back'] === 0) data-lit @endif></i>@endforeach</span></td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
        <ul class="card-key">
            @foreach (App\Garmin\Stimulus::familyLabels() as $family => $label)
                @if (in_array($family, array_column($sessions, 'family'), true))
                    <li><i class="kind" data-kind="{{ $family }}"></i>{{ $label }}</li>
                @endif
            @endforeach
        </ul>
        <div class="day-list" style="--rows: {{ $area['calendar']['crowd'] }}">
            <p class="num" data-at="name">{{ $area['cursor']['names'][0] }}</p>
            <ul class="num" data-at="effects">
                @forelse ($area['calendar']['sessions'][0] ?? [] as $session)
                    <li><i class="kind" data-kind="{{ $session['family'] }}"></i><span>{{ $session['label'] }}</span><span>{{ __('aerobic') }} <b>{{ NumberFormat::reading($session['aerobic'], 1) }}</b></span><span>{{ __('anaerobic') }} <b>{{ NumberFormat::reading($session['anaerobic'], 1) }}</b></span></li>
                @empty
                    <li><span>{{ __('no session') }}</span></li>
                @endforelse
            </ul>
        </div>
    @endif
    <dl class="facts">
        <div><dt>{{ __('Mix by Firstbeat') }}</dt><dd>{{ __('2 to 3 easy') }}</dd><dd>{{ __('for each hard session') }}</dd></div>
        <div><dt>{{ __('Value') }}</dt><dd>{{ __('Estimate') }}</dd><dd>{{ __('anaerobic too low without pace or power') }}</dd></div>
        @foreach ($effect['heat'] as $fact)
            <div><dt>{{ $fact['label'] }}</dt><dd class="num">{{ $fact['value'] }}</dd><dd>{{ $fact['note'] }}</dd></div>
        @endforeach
    </dl>
</section>
