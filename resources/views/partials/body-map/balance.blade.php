{{-- ------------------------------------------------- opposing halves --}}
{{-- One scale for all pairs, so a long bar is many sets and a lopsided one
     is many more on one side. What both sides share is quiet, what one has
     beyond the other stands out; whether that is wanted is the athlete's
     business. --}}
@if ($balance !== null)
    @php
        $names = [
            'push_pull' => [__('Push'), __('Pull')],
            'quads_hamstrings' => [$zoneLabels['QUADRICEPS'], $zoneLabels['HAMSTRING']],
            'upper_lower' => [__('Upper body'), __('Lower body')],
        ];
        $most = max(1, ...array_merge(...array_values($balance['pairs'])));
        $sets = fn (float $sets): string => App\Garmin\NumberFormat::upTo($sets, 1);
    @endphp
    <div class="card insight">
        <div class="card-head">
            <h2 class="card-name">{{ __('Balance') }}</h2>
            <p class="card-figure num">{{ __(':sets recorded sets, :days days', ['sets' => $balance['sets'], 'days' => App\Garmin\MuscleBalance::DAYS]) }}</p>
        </div>
        <ul class="balance num">
            @foreach ($balance['pairs'] as $pair => [$a, $b])
                <li style="--a: {{ round($a / $most, 3) }}; --b: {{ round($b / $most, 3) }}; --both: {{ round(min($a, $b) / $most, 3) }}">
                    <span class="balance-side">{{ $names[$pair][0] }} <b>{{ $sets($a) }}</b></span>
                    <i class="balance-bar" aria-hidden="true"></i>
                    <span class="balance-side"><b>{{ $sets($b) }}</b> {{ $names[$pair][1] }}</span>
                    <span class="balance-ratio">{{ $b > 0 && $a > 0 ? App\Garmin\NumberFormat::format($a / $b, 1).' : 1' : '–' }}</span>
                </li>
            @endforeach
        </ul>
        <ul class="card-key">
            <li><i class="card-key-surplus"></i>{{ __('surplus') }}</li>
        </ul>
    </div>
@endif
