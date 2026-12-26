@php
    // Organ pictograms for the detail panels: minimal line art, tinted
    // by status ink. Drawn inline, stroke follows currentColor.
    $organs = [
        'heart' => '<path d="M12 20.5C7 16.5 3.5 13 3.5 9.3 3.5 6.4 5.7 4.5 8.2 4.5c1.6 0 3 .8 3.8 2.1C12.8 5.3 14.2 4.5 15.8 4.5c2.5 0 4.7 1.9 4.7 4.8 0 3.7-3.5 7.2-8.5 11.2Z"/><polyline points="5.5 12 9 12 10.5 9.5 12.5 14.5 14 11.5 15.2 12 18.5 12"/>',
        'head' => '<path d="M17.5 13.2A7 7 0 1 1 10.8 4.5a5.6 5.6 0 0 0 6.7 8.7Z"/>',
        'lungs' => '<path d="M12 4v6.5"/><path d="M9.8 8.5c-.9-1-2.3-1.4-3.5-.7C4.2 9 3 11.6 3 14.6c0 2.3.6 4 2.3 4.7 1.8.8 4-.2 4.4-2 .2-.9.2-2.2.2-3.8 0-2-.1-4-.1-5Z"/><path d="M14.2 8.5c.9-1 2.3-1.4 3.5-.7C19.8 9 21 11.6 21 14.6c0 2.3-.6 4-2.3 4.7-1.8.8-4-.2-4.4-2-.2-.9-.2-2.2-.2-3.8 0-2 .1-4 .1-5Z"/>',
        'core' => '<path d="M12 3.5v17"/><path d="M12 6.5c-2.4 0-4.1 1-5.4 2.6M12 6.5c2.4 0 4.1 1 5.4 2.6"/><path d="M12 11c-2 0-3.5.8-4.6 2.2M12 11c2 0 3.5.8 4.6 2.2"/><path d="M12 15.4c-1.5 0-2.7.6-3.6 1.7M12 15.4c1.5 0 2.7.6 3.6 1.7"/>',
        'metabolism' => '<path d="M13.5 3.5c.6 2.5-.3 4-1.8 5.5-1.7 1.7-3.4 3.4-3.4 6.2a5.7 5.7 0 0 0 11.4 0c0-2-1-3.6-2.2-5-.5 1.1-1.2 1.8-2.1 2.2.3-3-1-6.7-1.9-8.9Z"/><path d="M10.5 15.8a2.6 2.6 0 0 0 3 2.9"/>',
    ];
    // Deviations first: the list is read from the top and usually only there.
    $rank = array_flip(['critical', 'serious', 'warning', 'good', 'none']);
    $sorted = collect($systems)->sortBy(fn (array $sys): int => $rank[$sys['status']]);
@endphp

{{-- ---------------------------------------------------- the detail --}}
{{-- On a wide page it takes the place of the outlook, beside the figure
     and above the ledger, so what opened it stays where it is. On a phone
     it is a sheet over the lower edge of the screen, which keeps the
     figure on screen behind it.

     Shown through `hidden` and not x-show, which waits for a timer before
     it lets anything appear: the page scrolls by what the panel measures
     and hands it the focus right after the tap. --}}
<p class="sr-only" role="status" x-text="selSystem?.label ?? selZone?.label ?? ''"></p>
<section class="bm-panel" x-ref="panel" hidden x-bind:hidden="!sel" x-bind:class="{ card: !narrow }" aria-labelledby="bm-panel-name">
    {{-- What the page measures to keep the tapped row in view. It stands
         still while the sheet inside it is still sliding in. --}}
    <div class="bm-berth" x-ref="detail">
        <div x-bind:class="{ 'bm-sheet': narrow && sel }">
            {{-- The head stays put while a sheet scrolls. Beside the name it
                 has the way to the next zone by load, or, for a pick from the
                 lists on a phone, a thumbnail: it answers the question the
                 figure cannot when it is a screen further up. --}}
            <div class="bm-sheet-head">
                <div class="bm-mini" aria-hidden="true" x-bind:hidden="!narrow || onStage">
                    @foreach (['anterior', 'posterior'] as $side)
                        <svg viewBox="{{ $sides[$side]['figureBox'] }}" class="bm-mini-fig">
                            @foreach ($sides[$side]['entries'] as $entry)
                                @php $zone = $entry['zone']; @endphp
                                <g class="bm-mini-zone"
                                   @if (isset($zones[$zone])) x-bind:class="{ 'bm-mini-on': sel === '{{ $zone }}' }" @endif>
                                    @foreach ($entry['polygons'] as $poly)
                                        <polygon points="{{ $poly }}" />
                                    @endforeach
                                </g>
                            @endforeach
                            @if ($side === 'anterior')
                                @foreach ($findings as $key => $f)
                                    @if (isset($systems[$key]))
                                        <circle class="bm-mini-dot" r="6"
                                                cx="{{ round($fig['x'] + $f['fx'] * $fig['w'], 1) }}"
                                                cy="{{ round($fig['y'] + $f['fy'] * $fig['h'], 1) }}"
                                                x-bind:class="{ 'bm-mini-on': sel === '{{ $key }}' }" />
                                    @endif
                                @endforeach
                            @endif
                        </svg>
                    @endforeach
                </div>
                <h2 id="bm-panel-name" x-text="selSystem?.label ?? selZone?.label ?? ''"></h2>
                <div class="bm-ways">
                    <button type="button" class="stage-btn" x-bind:hidden="!selZone?.hasData || (narrow && !onStage)"
                            x-on:click="step(-1)" aria-label="{{ __('Previous zone') }}">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m14.5 6-6 6 6 6" /></svg>
                    </button>
                    <button type="button" class="stage-btn" x-bind:hidden="!selZone?.hasData || (narrow && !onStage)"
                            x-on:click="step(1)" aria-label="{{ __('Next zone') }}">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9.5 6 6 6-6 6" /></svg>
                    </button>
                    <button type="button" class="stage-btn bm-sheet-close" x-on:click="sel = null" aria-label="{{ __('Close the detail') }}">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m7 7 10 10M17 7 7 17" /></svg>
                    </button>
                </div>
                <div class="bm-reading">
                    {{-- The word leads and the figure follows: a decayed estimate
                         off one athlete's ninety days cannot carry the precision
                         two digits imply. --}}
                    <p x-bind:hidden="!selZone">
                        <i class="bm-swatch" x-bind:data-unknown="!selZone?.hasData" x-bind:style="{ background: selZone?.hasData && fillOf(sel) }" aria-hidden="true"></i>
                        <b x-text="selZone?.hasData ? scale.bandLabels[readings[sel]?.band] : @js(__('no data'))"></b>
                        <span class="num" x-bind:hidden="!selZone?.hasData"><span x-text="readings[sel]?.freshness"></span>&nbsp;{{ __('% fresh') }}</span>
                    </p>
                    <p x-bind:hidden="!selSystem"><span class="pill" x-bind:data-status="selSystem?.status" x-text="statusLabels[selSystem?.status]"></span></p>
                </div>
            </div>

            {{-- One muscle zone. Everything in it that depends on the moment is
                 written by the component, so the axis moves it without the
                 panel being rebuilt under the reader. --}}
            <div class="insight" x-bind:hidden="!selZone" x-data="bodyInsights('detail', @js($moments() + ['advice' => $advice()]))">
                @if ($timeline !== null)
                    <div x-bind:hidden="!selZone?.hasData">
                        <div class="course" role="img" x-effect="open()" aria-label="{{ __('Load over 14 days back and 3 ahead') }}"
                             x-on:pointerdown="grab($event)" x-on:pointermove="drag($event)">
                            <span class="course-key"><i></i>{{ __('fresh from :percent %', ['percent' => App\Garmin\MuscleFreshness::FRESH_FROM]) }}</span>
                            <div class="course-plot">
                                <svg viewBox="0 0 1000 100" preserveAspectRatio="none" aria-hidden="true">
                                    <defs>
                                        <linearGradient id="bm-course-ramp" gradientUnits="userSpaceOnUse" x1="0" y1="100" x2="0" y2="0">
                                            <stop offset="0" style="stop-color: var(--load-0)" />
                                            @foreach (App\View\Components\BodyMap::rampLoads() as $step => $load)
                                                <stop offset="{{ $load }}%" style="stop-color: var(--load-{{ $step }})" />
                                            @endforeach
                                        </linearGradient>
                                    </defs>
                                    <path class="course-area" fill="url(#bm-course-ramp)" />
                                    <path class="course-area course-ahead" fill="url(#bm-course-ramp)" />
                                    <x-stroke-ramp id="bm-course-line" ramp="bm-course-ramp">
                                        <path class="course-line" />
                                        <path class="course-line course-ahead" />
                                    </x-stroke-ramp>
                                </svg>
                                <span class="course-free"></span>
                                <span class="course-marks"></span>
                                <i class="course-back"></i>
                                <span class="course-back-name num"></span>
                                <span class="course-cursor"><i></i><span class="ledger-flag num"></span></span>
                            </div>
                            <div class="course-days num">
                                @foreach ($timeline['days'] as $i => $day)
                                    @if (date('N', $day) === '1')
                                        <span style="--x: {{ round($i / count($timeline['days']), 4) }}">{{ $i > App\Garmin\MuscleTimeline::PAST_DAYS ? '' : $dayName($day) }}</span>
                                    @endif
                                @endforeach
                            </div>
                        </div>

                        <p class="advice"><span>{{ __('Recommendation') }}</span> <b data-out="advice"></b></p>

                        <div class="reasons" x-effect="paint()">
                            <dl class="facts">
                                <div>
                                    <dt>{{ __('Ready from') }}</dt>
                                    <dd class="num" data-out="free"></dd>
                                    <dd data-out="freeNote"></dd>
                                </div>
                                <div>
                                    <dt>{{ __('Last loaded') }}</dt>
                                    <dd class="num" data-out="last"></dd>
                                    <dd data-out="lastNote"></dd>
                                </div>
                                <div>
                                    <dt>{{ __('Sets, 7 days') }}</dt>
                                    <dd class="num"><span data-out="sets"></span><span class="bullet" aria-hidden="true"></span></dd>
                                    <dd class="num">{{ __('corridor :low to :high', $corridor) }}</dd>
                                </div>
                                <div>
                                    <dt>{{ __('Load, 7 days') }}</dt>
                                    <dd class="num"><span data-out="volume"></span> <small>{{ __('pts') }}</small></dd>
                                    <dd class="num" data-out="volumeNote"></dd>
                                </div>
                            </dl>

                            {{-- Which sessions put the load here, and how much of
                                 it was measured. This is what lets a mapping error
                                 be caught, and it is visible nowhere else. --}}
                            <div class="sources">
                                <h3>{{ __('Loaded by') }}</h3>
                                <ol></ol>
                                <p class="measured num" data-out="measured"></p>
                            </div>
                        </div>
                    </div>
                @endif

                <dl class="facts" x-bind:hidden="!selZone || selZone.hasData">
                    <div>
                        <dt>{{ __('Hatched') }}</dt>
                        <dd>{{ __('unknown') }}</dd>
                        <dd>{{ __('neither fresh nor loaded') }}</dd>
                    </div>
                    <div>
                        <dt>{{ __('Fills from') }}</dt>
                        <dd>{{ __('strength sets') }}</dd>
                        <dd>{{ __('with the matching exercise picked') }}</dd>
                    </div>
                    <div>
                        <dt>{{ __('Never from') }}</dt>
                        <dd>{{ __('runs and circuits') }}</dd>
                        <dd>{{ __('without recorded sets') }}</dd>
                    </div>
                </dl>

                {{-- A complaint sits with the zone it was reported on and beside
                     the load, never mixed into it: one athlete's log carries no
                     causality. --}}
                <template x-if="selZone?.symptom">
                    <p class="reported"><i class="ledger-symptom" aria-hidden="true">!</i>
                        <b x-text="selZone.symptom.symptom"></b>
                        <span class="num">{{ __('reported') }} <span x-text="selZone.symptom.date"></span></span>
                    </p>
                </template>
            </div>

            {{-- One block per body system, rendered here so the panel can carry
                 its course and the heart rate zones without pushing them through
                 the page's state. --}}
            @foreach ($systems as $sysKey => $sys)
                <div class="insight" hidden x-bind:hidden="sel !== '{{ $sysKey }}'">
                    @php $course = $sys['spark'] ?? []; @endphp
                    @if ($sys['status'] === 'none')
                        <dl class="rows">
                            <div>
                                <dt>{{ __('Fills from') }}</dt>
                                <dd>{{ $sys['sparkLabel'] }}</dd>
                            </div>
                        </dl>
                    @else
                        <div class="system">
                            <p class="system-value">
                                @if (isset($organs[$sysKey]))
                                    <svg viewBox="0 0 24 24" width="34" height="34" fill="none" stroke="currentColor" stroke-width="1.7"
                                         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"
                                         style="color: var(--status-{{ $sys['status'] }}-ink)">{!! $organs[$sysKey] !!}</svg>
                                @endif
                                <span class="num">{{ $sys['value'] }}</span>
                            </p>
                            @if (count($course) >= 3)
                                <figure class="trend">
                                    <figcaption>{{ $sys['sparkLabel'] ?? '' }}</figcaption>
                                    <x-spark :points="$course" :width="420" :height="88" />
                                    <span class="num">{{ App\Garmin\NumberFormat::upTo(max($course), 1) }}</span>
                                    <span class="num">{{ App\Garmin\NumberFormat::upTo(min($course), 1) }}</span>
                                </figure>
                            @endif
                        </div>
                        <p class="advice"><span>{{ __('Recommendation') }}</span> <b>{{ $sys['recommendation'] }}</b></p>
                    @endif

                    @if (! empty($sys['facts']))
                        <dl class="rows num">
                            @foreach ($sys['facts'] as $fact)
                                <div>
                                    <dt>{{ $fact['label'] }}</dt>
                                    <dd>{{ $fact['value'] }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    @endif

                    @if (($sys['zones'] ?? null) !== null)
                        <div class="hr-zones">
                            <h3>{{ __('HR zones') }}, bpm</h3>
                            <ol class="num">
                                @foreach ($sys['zones']['floors'] as $i => $from)
                                    @php $to = $sys['zones']['floors'][$i + 1] ?? $sys['zones']['max']; @endphp
                                    <li style="--z: {{ $i + 1 }}; --span: {{ max(1, $to - $from) }}">
                                        <b>Z{{ $i + 1 }}</b>
                                        <span class="sr-only">{{ __(':low to :high', ['low' => $from, 'high' => $to]) }}</span>
                                        <span aria-hidden="true">{{ $from }}</span>
                                        @if ($loop->last)
                                            <span aria-hidden="true">{{ $to }}</span>
                                        @endif
                                    </li>
                                @endforeach
                            </ol>
                        </div>
                    @endif

                    @if (($sys['help'] ?? null) !== null)
                        <dl class="rows">
                            <div>
                                <dt>SpO2</dt>
                                <dd>{{ $sys['help'] }}</dd>
                            </div>
                        </dl>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
</section>

{{-- ------------------------------------------------ the five systems --}}
{{-- Stays put while a detail is open: it is the way between the
     findings, and on a phone the only one a finger can be sure to hit. --}}
<div class="card insight">
    <div class="card-head"><h2 class="card-name">{{ __('Findings') }}</h2></div>
    <ul class="findings">
        @foreach ($sorted as $key => $sys)
            <li>
                <button type="button" class="finding-row" data-status="{{ $sys['status'] }}"
                        x-bind:aria-pressed="sel === '{{ $key }}' ? 'true' : 'false'"
                        x-on:click="toggle('{{ $key }}', $event.currentTarget)">
                    <span class="finding-name">{{ $sys['label'] }}</span>
                    <span class="finding-value num">{{ $sys['value'] }}</span>
                    <span class="finding-spark" aria-hidden="true"><x-spark :points="$sys['spark'] ?? []" :width="88" :height="28" /></span>
                    @if ($sys['status'] !== 'none')
                        <span class="pill" data-status="{{ $sys['status'] }}">{{ $statusLabels[$sys['status']] }}</span>
                    @endif
                </button>
            </li>
        @endforeach
    </ul>
</div>
