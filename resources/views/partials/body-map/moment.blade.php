{{-- Which moment a card shows once the axis has left now, and the way
     back. Its room is taken from the start, so nothing moves when it
     appears; at now it says nothing the page does not already say. --}}
<button type="button" class="moment num" style="visibility: hidden"
        x-bind:style="{ visibility: at === null ? 'hidden' : 'visible' }" x-on:click="toNow()">
    <span x-text="fmtMoment(t)"></span>
    <svg viewBox="0 0 16 16" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2"
         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 8a5 5 0 1 0 1.6-3.7M3 2.5v3h3" /></svg>
    <span class="sr-only">{{ __('back to now') }}</span>
</button>
