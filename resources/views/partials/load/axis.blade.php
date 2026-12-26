{{-- The time all strips of a card stand on: one line through each of them where
     a label begins. --}}
<div class="plot-axis num" aria-hidden="true">
    @foreach ($area['ticks'] as $tick)
        <span @if ($tick['minor']) data-minor @endif style="--x: {{ round($tick['day'] / $area['days'], 5) }}">{{ $tick['label'] }}</span>
    @endforeach
</div>
