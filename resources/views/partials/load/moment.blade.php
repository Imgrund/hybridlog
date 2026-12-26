{{-- Which day a card speaks about once the cursor has left today, and the way
     back. Its room is taken from the start, so nothing moves when it appears;
     at rest it says nothing the page does not already say. --}}
<button type="button" class="moment num" data-today>
    <span data-at="day">{{ __('today') }}</span>
    <svg viewBox="0 0 16 16" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2"
         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 8a5 5 0 1 0 1.6-3.7M3 2.5v3h3" /></svg>
    <span class="sr-only">{{ __('back to today') }}</span>
</button>
