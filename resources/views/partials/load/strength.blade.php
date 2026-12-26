{{-- ---------------------------------------------- strength progression --}}
{{-- One row per movement and one question each: is the top weight still
     climbing. Only present while the mirror holds set recordings at all. --}}
@php
    use App\Garmin\NumberFormat;
    use App\View\Dashboard\Plot;

    $strength = $area['strength'];
@endphp
<section class="card insight" data-card="strength" aria-labelledby="load-strength" @if ($strength === null) hidden @endif>
    @if ($strength !== null)
        <div class="card-head">
            <h2 class="card-name" id="load-strength">{{ __('Strength progression') }}</h2>
            @php $name = $strength['weeks'] === [] ? '' : __(':week so far', ['week' => end($strength['weeks'])]); @endphp
            <p class="card-figure num" data-widest="{{ $name }}"><span data-at="week">{{ $name }}</span></p>
        </div>
        @if ($strength['rows'] === [])
            <p class="blank">{{ __('No recorded set in this window') }}</p>
        @else
            <ul class="lifts">
                @foreach ($strength['rows'] as $i => $row)
                    @php
                        $unit = $row['weighted'] ? 'kg' : __('reps');
                        $known = array_filter($row['values'], fn (int|float|null $value): bool => $value !== null);
                        $spread = $known === [] ? 1 : max(max($known) - min($known), max($known) * 0.1);
                        $plot = new Plot(count($row['values']), $known === [] ? 0 : min($known) - $spread * 0.3, $known === [] ? 1 : max($known) + $spread * 0.15);
                        $best = $row['best'];
                        $running = array_key_last($row['values']);
                    @endphp
                    <li class="lift">
                        <h3>{{ $row['label'] }}</h3>
                        <p class="lift-now num"><b data-at="exercise:{{ $i }}">{{ $row['last'] === null ? '–' : NumberFormat::upTo($row['last']['value'], 1) }}</b> <small>{{ $unit }}@if ($row['last'] !== null && $row['last']['week'] !== $running)<span data-at="stamp"> · {{ $row['last']['name'] }}</span>@endif</small></p>
                        @if (count($known) > 1)
                            <div class="plot lift-plot" data-weeks="{{ count($row['values']) }}" data-min="{{ $plot->min }}" data-max="{{ $plot->max }}" aria-hidden="true">
                                <span class="level" style="--y: {{ $plot->share($best['value']) }}"></span>
                                <svg viewBox="0 0 100 100" preserveAspectRatio="none"><path class="line line-quiet" d="{{ $plot->line($row['values']) }}" /></svg>
                                <i class="best" style="--x: {{ $plot->x($best['week']) / 100 }}; --y: {{ $plot->share($best['value']) }}"></i>
                                <i class="plot-dot plot-dot-small" data-dot="exercise:{{ $i }}" style="--x: {{ $plot->x($row['last']['week']) / 100 }}; --y: {{ $plot->share($row['last']['value']) }}"></i>
                            </div>
                            <p class="lift-best num"><i class="best" aria-hidden="true"></i>{{ __('Best') }} <b>{{ NumberFormat::upTo($best['value'], 1) }} {{ $unit }}</b>, {{ $best['week'] === $running ? __('this week') : $best['name'] }}@if ($row['stagnation']) · {{ __('unchanged for :weeks weeks', ['weeks' => $row['stagnation']['weeks']]) }}@endif</p>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
        <dl class="facts">
            <div><dt>{{ __('Basis') }}</dt><dd>{{ __('Set data') }}</dd><dd>{{ __('circuits without it are missing') }}</dd></div>
            @if (collect($strength['rows'])->contains('unclassified', true))
                <div><dt>{{ __('Unclassified') }}</dt><dd>{{ __('circuit work') }}</dd><dd>{{ __('movements the watch cannot name') }}</dd></div>
            @endif
            @if ($strength['others'] > 0)
                <div><dt>{{ __('Most trained') }}</dt><dd class="num">{{ count($strength['rows']) }} <small>{{ __('of :count', ['count' => count($strength['rows']) + $strength['others']]) }}</small></dd><dd>{{ __('movements') }}</dd></div>
            @endif
        </dl>
    @endif
</section>
