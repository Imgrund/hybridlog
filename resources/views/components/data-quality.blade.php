@props(['quality', 'demo' => false, 'seeded' => false, 'fetching' => false])

{{-- One line for how complete the data under this page is: last fetch,
     watch sync, and a session the burn suggests but no activity records.

     Always visible, because a strip that only appears when something is
     wrong teaches nobody where to look, and its absence then means "no
     news" and "not rendered" at once. It states facts in the same register
     whether or not they are gaps; only a real gap earns the marker, and
     even that is a dot rather than a colour. The reasons open over the
     page, so the normal state costs one line and reading them moves
     nothing.

     Nothing here notifies. This is a line one reads before trusting a
     number, not an alert that interrupts a day. --}}
@php
    ['fetch' => $fetch] = $quality['flags'];
    $others = array_filter(\Illuminate\Support\Arr::except($quality['flags'], 'fetch'));
    $details = array_filter($others, fn (array $flag): bool => $flag['detail'] !== null);
@endphp

@if ($demo)
    {{-- On a public demo every one of those facts would say something
         untrue: there is no watch and no scheduled fetch, and by the
         evening the seed's own timestamp reads as a fetch that stopped
         running. So the line says what is actually the case. --}}
    <p class="dq dq-line">
        <span class="dq-item">{{ __('Public demo') }}</span>
        <span class="dq-item">{{ __('Generated data') }}</span>
        <span class="dq-item">{{ __('Nightly reset') }}</span>
    </p>
@else
    <div class="dq" x-data="{ open: false }" @click.outside="open = false"
         @keydown.escape.stop="open = false; $refs.more?.focus()">
        <div class="dq-line">
            {{-- A local installation seeded for a look around: the numbers
                 are generated, everything else about it is real. --}}
            @if ($seeded)
                <span class="dq-item">{{ __('Demo data') }}</span>
            @endif
            {{-- The age of everything below, which makes it the one honest
                 place to ask for something newer. A link rather than a
                 button, so it works before Alpine and keeps whichever
                 range is being read. It gains a turning arrow while a
                 fetch is under way, from wherever it was started; at rest
                 it has none, because the button beside it that asks Garmin
                 already wears one. --}}
            <a href="{{ url()->full() }}" class="dq-item dq-reload" @if ($fetch['gap']) data-gap="true" @endif
               title="{{ __('Reload the view to see whether new data has arrived.') }}">
                @if ($fetching)
                    <svg class="icon-spin" viewBox="0 0 24 24" width="11" height="11" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M23 4v6h-6"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
                @endif
                {{ $fetch['label'] }}
            </a>
            @foreach ($others as $flag)
                <span class="dq-item" @if ($flag['gap']) data-gap="true" @endif>{{ $flag['label'] }}</span>
            @endforeach
            @if ($details !== [])
                <button type="button" class="dq-more" x-ref="more" @click="open = !open"
                        :aria-expanded="open" aria-controls="dq-details">{{ $quality['gaps'] > 0
                    ? trans_choice('{1}:count gap|[2,*]:count gaps', $quality['gaps'], ['count' => $quality['gaps']])
                    : __('details') }}</button>
            @endif
        </div>
        @if ($details !== [])
            <ul id="dq-details" class="dq-details" role="list" x-show="open" x-cloak>
                @foreach ($details as $flag)
                    <li><b>{{ $flag['label'] }}</b> {{ $flag['detail'] }}</li>
                @endforeach
            </ul>
        @endif
    </div>
@endif
