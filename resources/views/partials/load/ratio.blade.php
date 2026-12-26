{{-- ------------------------------------------------ answer: the ratio --}}
{{-- The figure and the word the corridor has for it lead, and the course says
     how the athlete got there. What used to be explained around them stands
     as facts below. --}}
@php
    use App\Garmin\NumberFormat;
    use App\Garmin\TrainingLoad;

    $ratio = $area['ratio'];
    $now = $ratio['now'];
    [$low, $high] = TrainingLoad::ACWR_CORRIDOR;
    $known = array_filter($ratio['values'], fn (?float $value): bool => $value !== null);
    $plot = new App\View\Dashboard\Plot($area['days'], min([0.5, ...$known]), max([1.6, ...$known]));
@endphp
<section class="card insight plate" data-card="ratio" aria-labelledby="load-ratio">
    <div class="card-head">
        <h2 class="card-name" id="load-ratio">{{ __('Load ratio') }}</h2>
        @include('partials.load.moment')
    </div>

    <p class="plate-answer" data-status="{{ $ratio['status'] }}">
        <b class="plate-figure num" data-at="ratio">{{ NumberFormat::reading($now['value'], 2) }}</b>
        <span class="plate-word" data-at="word">{{ TrainingLoad::acwrWords()[$ratio['status']] }}</span>
    </p>

    @if ($known !== [])
        <div class="tracks" data-days="{{ $area['days'] }}" role="img"
             aria-label="{{ __('Load ratio over :days days, corridor :low to :high', ['days' => $area['days'], 'low' => NumberFormat::format($low, 1), 'high' => NumberFormat::format($high, 1)]) }}">
            @include('partials.load.axis')
            <div class="plot plate-plot" data-min="{{ $plot->min }}" data-max="{{ $plot->max }}">
                <div class="corridor" style="--from: {{ $plot->y($high) }}; --to: {{ $plot->y($low) }}">
                    <span class="num">{{ NumberFormat::format($high, 1) }}</span>
                    <span class="num">{{ NumberFormat::format($low, 1) }}</span>
                </div>
                <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                    <linearGradient id="ratio-ink" gradientUnits="userSpaceOnUse" x1="0" y1="0" x2="0" y2="100">
                        <stop class="ink-over" offset="{{ $plot->y($high) }}%" /><stop class="ink-inside" offset="{{ $plot->y($high) }}%" />
                        <stop class="ink-inside" offset="{{ $plot->y($low) }}%" /><stop class="ink-under" offset="{{ $plot->y($low) }}%" />
                    </linearGradient>
                    <x-stroke-ramp id="ratio-line" ramp="ratio-ink"><path class="line" d="{{ $plot->line($ratio['values']) }}" /></x-stroke-ramp>
                </svg>
                <i class="plot-dot" data-dot="ratio" style="--x: {{ $plot->x($area['days'] - 1) / 100 }}; --y: {{ $now['value'] === null ? 0 : $plot->share($now['value']) }}" @if (end($ratio['values']) === null) hidden @endif></i>
            </div>
            @include('partials.load.playhead')
        </div>
    @endif

    <dl class="facts plate-facts">
        @if ($now['value'] === null)
            <div><dt>{{ __('Ratio from') }}</dt><dd>{{ __(':count days of training', ['count' => TrainingLoad::CHRONIC_DAYS]) }}</dd></div>
        @else
            <div><dt>{{ __('Acute, 7 days') }}</dt><dd class="num" data-at="acute">{{ NumberFormat::reading($now['acute']) }}</dd></div>
            <div><dt>{{ __('Chronic, weekly Ø') }}</dt><dd class="num" data-at="chronic">{{ NumberFormat::reading($now['chronic']) }}</dd></div>
            <div><dt>{{ __('Days in the corridor') }}</dt>
                <dd class="num">{{ $ratio['inside'] }} <small>{{ __('of :count', ['count' => $ratio['known']]) }}</small></dd></div>
        @endif
        <div><dt>{{ __('Source') }}</dt>
            <dd>{{ $now['source'] === 'garmin' ? 'Garmin' : __('own calculation') }}</dd>
            <dd>{{ $ratio['asOf'] === null ? __('7 days against 28') : __('as of :day', ['day' => $ratio['asOf']]) }}</dd></div>
        <div><dt>{{ __('Corridor') }}</dt><dd>{{ __('Guideline') }}</dd><dd>{{ __('not a validated risk score') }}</dd></div>
        <div><dt>{{ __('Strength & HIIT') }}</dt><dd>{{ __('Load too low') }}</dd><dd>{{ __('without a chest strap') }}</dd></div>
    </dl>
</section>
