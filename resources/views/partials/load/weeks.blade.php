{{-- ------------------------------------------ strength against intensity --}}
{{-- Whether heavy weeks crowd out the engine work is read by looking down one
     column, so both stand on the same weeks and nothing has to be laid over
     anything. The running week is an outline: it is not finished. --}}
@php
    use App\Garmin\NumberFormat;
    use App\View\Dashboard\Plot;

    $weeks = $area['weeks']['weeks'];
    [$from, $to] = $area['weeks']['corridor'];
    $total = fn (array $week): ?int => $week['moderate'] === null ? null : $week['moderate'] + $week['vigorous'];
    $strength = Plot::fromZero(count($weeks), array_column($weeks, 'strength'));
    $lifted = array_filter(array_column($weeks, 'strength')) !== [];
    $minutes = Plot::fromZero(count($weeks), [$to, ...array_map($total, $weeks)]);
    $now = end($weeks);
    $months = array_keys(array_filter(array_column($weeks, 'month')));
    $minor = count($weeks) * 7 <= App\View\Dashboard\DayAxis::CROWDED ? [] : array_filter(
        $months, fn (int $i): bool => App\View\Dashboard\DayAxis::minor($i, count($months)), ARRAY_FILTER_USE_KEY,
    );
@endphp
<section class="card insight" data-card="weeks" aria-labelledby="load-weeks">
    <div class="card-head">
        <h2 class="card-name" id="load-weeks">{{ __('Strength and intensity per week') }}</h2>
        @php $name = __(':week so far', ['week' => $now['name']]); @endphp
        <p class="card-figure num" data-widest="{{ $name }}"><span data-at="week">{{ $name }}</span></p>
    </div>
    <div class="weeks" style="--weeks: {{ count($weeks) }}" role="img"
         aria-label="{{ __('Strength load and intensity minutes of :count weeks', ['count' => count($weeks)]) }}">
        <p class="weeks-name"><span>{{ __('Strength load') }}</span> <b class="num" data-at="week-strength">{{ NumberFormat::format($now['strength']) }}</b></p>
        <span class="weeks-level" aria-hidden="true">@if ($lifted)<span class="num">{{ NumberFormat::format($strength->max) }}</span>@endif</span>
        <p class="weeks-name"><span>{{ __('Intensity minutes') }}</span> <b class="num" data-at="week-minutes">{{ NumberFormat::reading($total($now)) }}</b> <small>min</small></p>
        <span class="weeks-level" aria-hidden="true"><span class="num">{{ NumberFormat::format($minutes->max) }}</span></span>
        <span class="weeks-corridor" style="--from: {{ $minutes->share($from) }}; --to: {{ $minutes->share($to) }}" aria-hidden="true"></span>
        @foreach ($weeks as $week)
            <div class="week" style="grid-column: {{ $loop->iteration }}" data-week="{{ $loop->remaining }}" @if ($loop->last) data-lit data-running @endif aria-hidden="true">
                @if ($week['strength'] > 0)
                    <i class="week-load" style="--v: {{ $strength->share($week['strength']) }}"></i>
                @endif
                @if ($total($week) > 0)
                    <span class="week-minutes" style="--v: {{ $minutes->share($total($week)) }}"><i style="--v: {{ $week['vigorous'] }}"></i><i style="--v: {{ $week['moderate'] }}"></i></span>
                @endif
                <span class="week-month" @if (in_array($loop->index, $minor, true)) data-minor @endif>{{ $week['month'] }}</span>
            </div>
        @endforeach
    </div>
    <ul class="card-key">
        <li><i class="sample" data-mark="vigorous"></i>{{ __('Vigorous, counted double') }}</li>
        <li><i class="sample" data-mark="moderate"></i>{{ __('Moderate') }}</li>
        <li><i class="sample" data-mark="band"></i>{{ __('WHO corridor') }} {{ __(':low to :high', ['low' => $from, 'high' => $to]) }}</li>
    </ul>
</section>
