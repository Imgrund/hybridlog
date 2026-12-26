{{-- The body map: one state (resources/js/body-map.js), several
     renderings of it. The stage carries the figure and the time axis and
     stays on screen on a wide page; everything that reads the figure
     scrolls beside it, or below it on a phone.

     Two things the figure carries beside the load, each on its own
     channel so the blue ramp keeps meaning exactly one thing: an edge on
     zones that need a decision today, and a marker where a symptom was
     reported.
     Polygons: MIT license, body-highlighter project family. --}}
@php
    $fig = $sides['anterior']['figure'];
    $windows = App\Garmin\MuscleFreshness::WINDOWS;
@endphp

<div class="body-atlas" x-data="bodyMap(@js($state()))" x-on:keydown.escape.window="sel = null">
    <div class="body-atlas-stage">
        @include('partials.body-map.stage')
    </div>
    <div class="body-atlas-side">
        @include('partials.body-map.outlook')
        @include('partials.body-map.zones')
        @include('partials.body-map.findings')
    </div>
</div>
