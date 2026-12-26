{{-- --------------------------------------------- HRV and resting pulse --}}
{{-- Every night against the athlete's own band. The nights inside it stay
     quiet, the ones outside are drawn, named by their shape and counted. The
     resting pulse runs below on the same nights, because one of the two
     moving alone is the milder finding. --}}
@php
    use App\Garmin\NumberFormat;
    use App\View\Dashboard\Plot;

    $hrv = $area['hrv'];
    $days = $area['days'];
    $last = $days - 1;
    $known = fn (array $values): array => array_filter($values, fn (?float $value): bool => $value !== null);
    $newest = fn (array $values): ?int => array_key_last($known($values));
    $pick = fn (string $where): array => array_map(fn (?float $v, ?string $w): ?float => $w === $where ? $v : null, $hrv['night'], $hrv['where']);
    $all = [...$known($hrv['night']), ...$known($hrv['mean']), ...$known($hrv['low']), ...$known($hrv['high'])];
    $night = $newest($hrv['night']);
    $mean = $newest($hrv['mean']);
    $pulse = $newest($hrv['rhr']);
    $low = $known($hrv['low']);
    $high = $known($hrv['high']);
    $judged = count(array_filter($hrv['where']));
    // Two rows of the page may be a day apart in the morning, before the
    // watch has synced: a figure that is not from today says so.
    $stamp = fn (?int $slot): ?string => $slot === null || $slot === $last ? null : __('as of :day', ['day' => $area['cursor']['names'][$last - $slot]]);
    $stamped = array_filter(array_map($stamp, [$night, $mean, $pulse])) !== [];
@endphp
<section class="card insight" data-card="hrv" aria-labelledby="load-hrv">
    <div class="card-head">
        <h2 class="card-name" id="load-hrv">{{ __('HRV and resting heart rate') }}</h2>
        @include('partials.load.moment')
    </div>

    <dl class="readouts">
        <div class="readout"><dt><i class="sample" data-mark="night"></i>{{ __('Night value') }}</dt>
            <dd class="num"><span data-at="night">{{ NumberFormat::reading($night === null ? null : $hrv['night'][$night]) }}</span> <small>ms</small></dd>@if ($stamped)<dd class="num" data-at="stamp">{{ $stamp($night) }}</dd>@endif</div>
        <div class="readout"><dt><i class="sample"></i>{{ __('Ø :days days', ['days' => 7]) }}</dt>
            <dd class="num"><span data-at="mean">{{ NumberFormat::reading($mean === null ? null : $hrv['mean'][$mean]) }}</span> <small>ms</small></dd>@if ($stamped)<dd class="num" data-at="stamp">{{ $stamp($mean) }}</dd>@endif</div>
        <div class="readout"><dt>{{ __('Resting HR') }}</dt>
            <dd class="num"><span data-at="rhr">{{ NumberFormat::reading($pulse === null ? null : $hrv['rhr'][$pulse]) }}</span> <small>bpm</small></dd>@if ($stamped)<dd class="num" data-at="stamp">{{ $stamp($pulse) }}</dd>@endif</div>
    </dl>

    @if ($all === [])
        <p class="blank">{{ __('No night with an HRV reading in this window') }}</p>
    @else
        @php
            $plot = new Plot($days, floor((min($all) - 2) / 10) * 10, ceil((max($all) + 2) / 10) * 10);
            $beats = $known($hrv['rhr']);
        @endphp
        <div class="tracks" data-days="{{ $days }}" style="--days: {{ $days }}" role="img"
             aria-label="{{ __('HRV of each night against the normal band, resting heart rate below, :days days', ['days' => $days]) }}">
            @include('partials.load.axis')
            <div class="plot hrv-plot" data-min="{{ $plot->min }}" data-max="{{ $plot->max }}">
                <span class="plot-name">{{ __('HRV in ms') }}</span>
                @foreach (range($plot->min, $plot->max, $plot->max - $plot->min > 60 ? 20 : 10) as $level)
                    <span class="level" style="--y: {{ $plot->share($level) }}"><span class="num">{{ NumberFormat::format($level) }}</span></span>
                @endforeach
                <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                    <path class="band" d="{{ $plot->area($hrv['high'], $hrv['low']) }}" />
                    <path class="night" d="{{ $plot->dots(array_map(fn (?float $v, ?string $w): ?float => in_array($w, ['below', 'above'], true) ? null : $v, $hrv['night'], $hrv['where'])) }}" />
                    <path class="line" d="{{ $plot->line($hrv['mean']) }}" />
                    <path class="night-above" d="{{ $plot->dots($pick('above')) }}" /><path class="night-above-core" d="{{ $plot->dots($pick('above')) }}" />
                    <path class="night-below" d="{{ $plot->dots($pick('below')) }}" />
                </svg>
                @if ($mean !== null)
                    <i class="plot-dot" data-dot="mean" style="--x: {{ $plot->x($mean) / 100 }}; --y: {{ $plot->share($hrv['mean'][$mean]) }}"></i>
                @endif
            </div>
            @if (count($beats) > 1)
                @php $strip = new Plot($days, min($beats) - 2, max($beats) + 2); @endphp
                <div class="plot pulse-plot" data-min="{{ $strip->min }}" data-max="{{ $strip->max }}">
                    <span class="plot-name">{{ __('Resting HR in bpm') }}</span>
                    @foreach (array_filter(range((int) ceil($strip->min), (int) floor($strip->max)), fn (int $v): bool => $v % 5 === 0) as $level)
                        <span class="level" style="--y: {{ $strip->share($level) }}"><span class="num">{{ $level }}</span></span>
                    @endforeach
                    <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true"><path class="line line-quiet" d="{{ $strip->line($hrv['rhr']) }}" /></svg>
                    <i class="plot-dot plot-dot-small" data-dot="rhr" style="--x: {{ $strip->x($pulse) / 100 }}; --y: {{ $strip->share($hrv['rhr'][$pulse]) }}"></i>
                </div>
            @endif
            @include('partials.load.playhead')
        </div>
    @endif

    <dl class="facts">
        @if ($judged > 0)
            <div><dt><i class="sample" data-mark="below"></i>{{ __('Nights below the band') }}</dt><dd class="num">{{ count($known($pick('below'))) }} <small>{{ __('of :count', ['count' => $judged]) }}</small></dd></div>
            <div><dt><i class="sample" data-mark="above"></i>{{ __('Nights above the band') }}</dt><dd class="num">{{ count($known($pick('above'))) }} <small>{{ __('of :count', ['count' => $judged]) }}</small></dd></div>
        @endif
        <div><dt><i class="sample" data-mark="band"></i>{{ __('Normal band') }}</dt>
            @if ($low === [])
                <dd>{{ __('none yet') }}</dd><dd>{{ __('Garmin is still collecting nights') }}</dd>
            @else
                <dd class="num">{{ __(':low to :high', ['low' => NumberFormat::format(end($low)), 'high' => NumberFormat::format(end($high))]) }} <small>ms</small></dd>
                @if (array_key_first($low) > 0)
                    <dd>{{ __('since :day', ['day' => $area['cursor']['names'][$last - array_key_first($low)]]) }}</dd>
                @endif
            @endif
        </div>
        @foreach ($hrv['heat'] as $fact)
            <div><dt>{{ $fact['label'] }}</dt><dd class="num">{{ $fact['value'] }}</dd><dd>{{ $fact['note'] }}</dd></div>
        @endforeach
    </dl>
</section>
