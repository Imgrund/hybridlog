{{-- ------------------------------------------ lead: fitness, fatigue, form --}}
{{-- Three questions on one row of days: how fit, how tired, and what is left
     of the first after the second. Form is the difference of the evening
     before, so it speaks about the morning of its day, and has its own strip
     with its own zero. The sessions under it are what moved all three. --}}
@php
    use App\Garmin\NumberFormat;
    use App\Garmin\Stimulus;
    use App\View\Dashboard\LoadArea;
    use App\View\Dashboard\Plot;
    use Illuminate\Support\Str;

    $form = $area['form'];
    $days = $area['days'];
    $last = $days - 1;
    $known = fn (array $values): array => array_filter($values, fn (?float $value): bool => $value !== null);
    // Air above the highest line for its name.
    $plot = Plot::fromZero($days, [1.12 * max([0, ...$known($form['fitness']), ...$known($form['fatigue'])])]);
    $strip = new Plot($days, min([-10, ...$known($form['form'])]), max([10, ...$known($form['form'])]));
    // One round level under the zero, the deepest that fits.
    $deep = -max(array_filter([10, 20, 50, 100], fn (int $level): bool => $level <= -$strip->min));
    $loads = array_map(fn (int $slot): int => LoadArea::load($form['sessions'][$last - $slot] ?? []), range(0, $last));
    $bars = Plot::fromZero($days, $loads);
    $today = $form['sessions'][0] ?? [];
    // Marks of what was done, as long as a day has the width for one.
    $shown = $days > 100 ? [] : array_filter($form['sessions'], fn (int $back): bool => $back <= $last, ARRAY_FILTER_USE_KEY);
    $kinds = array_intersect_key(Stimulus::familyLabels(), array_flip(array_column(array_merge(...$shown), 'family')));

    // Where the lines are named on a narrow plot: over the higher one and
    // under the lower one of the last stretch, so neither runs through a word.
    $tail = [...$known(array_slice($form['fitness'], -(int) ceil($days / 4))), ...$known(array_slice($form['fatigue'], -(int) ceil($days / 4)))];
    $fitter = ($form['fitness'][$last] ?? 0) >= ($form['fatigue'][$last] ?? 0);
    $names = [
        ['name' => __('Fitness'), 'end' => $form['fitness'][$last], 'above' => $fitter],
        ['name' => __('Fatigue'), 'end' => $form['fatigue'][$last], 'above' => ! $fitter],
    ];
    // Side by side the names need a line of text between them.
    $apart = $tail === [] ? 0 : max(0, 9 - abs($plot->y($names[0]['end'] ?? 0) - $plot->y($names[1]['end'] ?? 0))) / 2;
@endphp
<section class="card insight lead" data-card="form" aria-labelledby="load-form">
    <div class="card-head">
        <h2 class="card-name" id="load-form">{{ __('Fitness, fatigue, form') }}</h2>
        @include('partials.load.moment')
    </div>

    <dl class="readouts">
        <div class="readout"><dt><i class="sample" data-mark="fitness"></i>{{ __('Fitness') }}</dt>
            <dd class="num" data-at="fitness">{{ NumberFormat::reading($form['fitness'][$last]) }}</dd><dd>{{ __('Ø :days days', ['days' => 42]) }}</dd></div>
        <div class="readout"><dt><i class="sample"></i>{{ __('Fatigue') }}</dt>
            <dd class="num" data-at="fatigue">{{ NumberFormat::reading($form['fatigue'][$last]) }}</dd><dd>{{ __('Ø :days days', ['days' => 7]) }}</dd></div>
        <div class="readout"><dt>{{ __('Form in the morning') }}</dt>
            <dd class="num" data-at="form">{{ NumberFormat::signed($form['form'][$last]) }}</dd><dd>{{ __('fitness minus fatigue of the day before') }}</dd></div>
        <div class="readout"><dt>{{ __('Load of the day') }}</dt>
            <dd class="num" data-at="load">{{ NumberFormat::reading(LoadArea::load($today) ?: null) }}</dd>
            {{-- Alone a session goes by its name, two go by their kinds, more
                 by their number. The calendar below names them all. --}}
            <dd data-at="kinds">
                @if (count($today) > 2)
                    <span>@foreach ($today as $session)<i class="kind" data-kind="{{ $session['family'] }}"></i>@endforeach<span>{{ trans_choice(':count session|:count sessions', count($today), ['count' => count($today)]) }}</span></span>
                @else
                    @forelse ($today as $session)
                        <span><i class="kind" data-kind="{{ $session['family'] }}"></i><span>{{ count($today) === 2 ? Str::before($session['label'], ': ') : $session['label'] }}</span></span>
                    @empty
                        {{ __('no session') }}
                    @endforelse
                @endif
            </dd></div>
    </dl>

    @if ($known($form['fitness']) === [])
        <p class="blank">{{ __('No session with a training load yet') }}</p>
    @else
        <div class="tracks" data-days="{{ $days }}" style="--days: {{ $days }}" role="slider" tabindex="0" aria-label="{{ __('Day') }}"
             aria-valuemin="{{ -$last }}" aria-valuemax="0" aria-valuenow="0"
             aria-valuetext="{{ __('Today') }}: {{ __('Fitness') }} {{ NumberFormat::reading($form['fitness'][$last]) }}, {{ __('Fatigue') }} {{ NumberFormat::reading($form['fatigue'][$last]) }}, {{ __('Form in the morning') }} {{ NumberFormat::signed($form['form'][$last]) }}">
            @include('partials.load.axis')
            <div class="plot lead-plot" data-min="0" data-max="{{ $plot->max }}">
                <span class="plot-name">{{ __('Ø load per day') }}</span>
                @foreach ($plot->levels() as $level)
                    <span class="level" style="--y: {{ $plot->share($level) }}"><span class="num">{{ NumberFormat::format($level) }}</span></span>
                @endforeach
                <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                    <linearGradient id="fitness-rise" gradientUnits="userSpaceOnUse" x1="0" y1="{{ $plot->y(max($known($form['fitness']))) }}" x2="0" y2="100">
                        <stop class="rise-high" offset="0" /><stop class="rise-mid" offset="0.4" /><stop class="rise-low" offset="1" />
                    </linearGradient>
                    <path class="rise" fill="url(#fitness-rise)" d="{{ $plot->area($form['fitness'], 0.0) }}" />
                    <path class="line line-quiet" d="{{ $plot->line($form['fatigue']) }}" />
                    <x-stroke-ramp id="fitness-line" ramp="fitness-rise">
                        <path class="line line-strong" d="{{ $plot->line(array_slice($form['fitness'], $form['warmup'], null, true)) }}" />
                        @if ($form['warmup'] > 0)
                            <path class="line line-strong line-ahead" d="{{ $plot->line(array_slice($form['fitness'], 0, $form['warmup'] + 1, true)) }}" />
                        @endif
                    </x-stroke-ramp>
                </svg>
                @foreach ($names as $i => $name)
                    @if ($name['end'] !== null)
                        <span class="line-name" data-side="{{ $name['above'] ? 'above' : 'below' }}" aria-hidden="true"
                              style="--end: {{ $plot->y($name['end']) + ($name['above'] ? -$apart : $apart) }}; --clear: {{ $plot->y($name['above'] ? max($tail) : min($tail)) }}">{{ $name['name'] }}</span>
                    @endif
                @endforeach
                <i class="plot-dot" data-dot="fitness" style="--x: {{ $plot->x($last) / 100 }}; --y: {{ $plot->share($form['fitness'][$last] ?? 0) }}"></i>
                <i class="plot-dot plot-dot-small" data-dot="fatigue" style="--x: {{ $plot->x($last) / 100 }}; --y: {{ $plot->share($form['fatigue'][$last] ?? 0) }}"></i>
            </div>

            <div class="plot form-plot" data-min="{{ $strip->min }}" data-max="{{ $strip->max }}">
                <span class="plot-name">{{ __('Form in the morning') }}</span>
                <span class="level level-zero" style="--y: {{ $strip->share(0) }}"><span class="num">0</span></span>
                <span class="level" style="--y: {{ $strip->share($deep) }}"><span class="num">{{ NumberFormat::signed($deep) }}</span></span>
                <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                    <clipPath id="form-above"><rect width="100" height="{{ $strip->y(0) }}" /></clipPath>
                    <clipPath id="form-below"><rect y="{{ $strip->y(0) }}" width="100" height="100" /></clipPath>
                    <path class="form-fresh" clip-path="url(#form-above)" d="{{ $strip->area($form['form'], 0.0) }}" />
                    <path class="form-tired" clip-path="url(#form-below)" d="{{ $strip->area($form['form'], 0.0) }}" />
                </svg>
                <i class="plot-dot plot-dot-small" data-dot="form" style="--x: {{ $strip->x($last) / 100 }}; --y: {{ $strip->share($form['form'][$last] ?? 0) }}"></i>
            </div>

            <div class="plot load-plot">
                <span class="plot-name">{{ __('Load per day') }}</span>
                <span class="level" style="--y: 1"><span class="num">{{ NumberFormat::format($bars->max) }}</span></span>
                <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                    <linearGradient id="load-rise" gradientUnits="userSpaceOnUse" x1="0" y1="0" x2="0" y2="100">
                        <stop class="rise-high" offset="0" /><stop class="rise-low" offset="1" />
                    </linearGradient>
                    <x-stroke-ramp id="load-line" ramp="load-rise"><path class="load-bars" d="{{ $bars->bars($loads) }}" /></x-stroke-ramp>
                </svg>
                @if ($kinds !== [])
                    <div class="load-kinds" @if ($days > 31) data-tight @endif aria-hidden="true">
                        @foreach ($shown as $back => $sessions)
                            @foreach ($sessions as $session)
                                <i class="kind" data-kind="{{ $session['family'] }}"
                                   style="--x: {{ $bars->x($last - $back) / 100 }}; --y: {{ $bars->share($loads[$last - $back]) }}; --row: {{ $loop->index }}"></i>
                            @endforeach
                        @endforeach
                    </div>
                @endif
            </div>
            @include('partials.load.playhead')
        </div>

        @if ($kinds !== [] || $form['warmup'] > 0)
            <ul class="card-key">
                @foreach ($kinds as $family => $label)
                    <li @if ($days > 31) data-tight @endif><i class="kind" data-kind="{{ $family }}"></i>{{ $label }}</li>
                @endforeach
                @if ($form['warmup'] > 0)
                    <li><i class="sample" data-mark="ahead"></i>{{ __('filling up, first :days days', ['days' => 42]) }}</li>
                @endif
            </ul>
        @endif
    @endif
</section>
