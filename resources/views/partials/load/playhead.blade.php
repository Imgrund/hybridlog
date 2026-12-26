{{-- The day the page speaks about, on its place in the axis. It rests on
     today, which is also where a finger finds it to pull it back. --}}
<div class="playhead" data-playhead style="--x: {{ ($area['days'] - 0.5) / $area['days'] }}" aria-hidden="true">
    <i></i><span class="ledger-flag num" data-flag>{{ __('Today') }}</span>
</div>
