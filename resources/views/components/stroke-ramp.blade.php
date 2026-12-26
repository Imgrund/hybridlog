@props(['id', 'ramp'])
{{-- Strokes in the colours of a gradient, by height. Safari shifts a gradient
     that lies on a non-scaling stroke along with the scroll position, so the
     strokes only cut the shape out and a field behind them has the colour. --}}
<mask id="{{ $id }}" style="mask-type: alpha">{{ $slot }}</mask>
<rect x="-5%" y="-10%" width="110%" height="120%" fill="url(#{{ $ramp }})" mask="url(#{{ $id }})" />
