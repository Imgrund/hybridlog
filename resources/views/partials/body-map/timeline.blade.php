{{-- The time axis: two training weeks, now, and what the decay makes of the
     next three days. One slider over all of it; its marks are drawn by the
     server, so the weeks are readable before a script has run. The list of
     zones and the days of every session are in the text further down, the
     marks here are decoration to a screen reader. --}}
@php $drawn = $axis(); @endphp
<div class="axis" x-bind:data-tense="tense" x-bind:data-window="lens === 'freshness' ? null : lens">
    <div class="axis-head">
        <button type="button" class="stage-btn axis-play" x-on:click="playing ? pause() : play()"
                aria-label="{{ __('Play the last two weeks') }}"
                x-bind:aria-label="playing ? @js(__('Pause')) : @js(__('Play the last two weeks'))">
            <svg viewBox="0 0 24 24" aria-hidden="true">
                <path class="axis-icon" x-show="!playing" d="M8.5 5.8v12.4L18.5 12Z" />
                <path class="axis-icon" x-show="playing" x-cloak d="M8 6h3v12H8zM13.5 6h3v12h-3z" />
            </svg>
        </button>
        <p class="axis-readout num">
            <strong x-text="fmtMoment(t)"></strong>
            <span class="axis-session" x-show="tense !== 'future' && lastSession" x-cloak>
                <i class="kind" x-bind:data-kind="lastSession?.family" aria-hidden="true"></i>
                <span x-text="lastWords"></span>
            </span>
            <span class="axis-ahead" x-show="tense === 'future'" x-cloak>{{ __('Without further training') }}</span>
        </p>
        <button type="button" class="axis-now" x-on:click="toNow()" x-bind:disabled="tense === 'now' && !playing">{{ __('Now') }}</button>
    </div>

    <div class="axis-track" x-ref="track" role="slider" tabindex="0"
         aria-label="{{ __('Moment on the body map') }}"
         aria-valuemin="{{ $timeline['from'] }}" aria-valuemax="{{ $timeline['to'] }}" aria-valuenow="{{ $timeline['now'] }}"
         x-bind:aria-valuenow="t" x-bind:aria-valuetext="spoken"
         x-on:keydown="stepTime($event)"
         x-on:pointerdown="scrubStart($event)" x-on:pointermove="scrubMove($event)"
         x-on:pointerup="scrubEnd($event)" x-on:pointercancel="scrubEnd($event)">
        <div class="axis-days" aria-hidden="true">
            @foreach ($drawn['days'] as $day)
                <span class="axis-day" @if ($day['today']) data-today @elseif ($day['ahead']) data-ahead @endif
                      @if ($day['week']) data-week @endif
                      style="left: {{ $day['left'] }}%; width: {{ $day['width'] }}%"><b>{{ $day['name'][0] }}<i>{{ $day['name'][1] }}</i></b></span>
            @endforeach
        </div>
        <div class="axis-ahead-field" aria-hidden="true" style="left: {{ $drawn['now'] }}%"></div>
        <svg class="axis-curve" x-ref="curve" viewBox="0 0 1000 100" preserveAspectRatio="none" aria-hidden="true">
            <path class="axis-curve-fill" x-bind:d="curve.area" />
            <path class="axis-curve-line" x-bind:d="curve.line" />
        </svg>
        <div class="axis-marks" aria-hidden="true">
            @foreach ($drawn['marks'] as $mark)
                <span class="axis-mark" data-session="{{ $mark['id'] }}"
                      x-bind:data-struck="struck?.id === '{{ $mark['id'] }}' ? '' : null"
                      style="left: {{ $mark['left'] }}%; --rise: {{ $mark['rise'] }}">
                    <i class="kind" data-kind="{{ $mark['family'] }}"></i>
                </span>
            @endforeach
        </div>
        <div class="axis-window" aria-hidden="true" x-cloak x-show="lens !== 'freshness'" x-bind:style="windowStyle"></div>
        <div class="axis-present" aria-hidden="true" style="left: {{ $drawn['now'] }}%"></div>
        <div class="axis-cursor" aria-hidden="true" style="left: {{ $drawn['now'] }}%" x-bind:style="{ left: share(t) + '%' }"></div>
    </div>
</div>
