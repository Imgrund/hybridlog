{{-- The page chrome: day, state of the data, actions, and the progress of
     a running fetch. One line on a wide page and two on a phone, because
     whatever stands here pushes the body down the screen. --}}
        @php
            $surfaceTitle = now()->isoFormat(__('dddd, MMMM D'));
            // Green only with evidence: a fetch that brought data back, and
            // no login failure since. Anything else (never fetched, or a
            // dead session) points at the sign-in, which is the one thing
            // that can be done about it from here.
            //
            // Block form rather than the parenthesised one: Blade's raw
            // pass pairs the short form with the next block terminator
            // anywhere in the file and swallows everything between, and
            // this file has such blocks below.
            $garminConnected = $dataStatus->lastFetch !== null && ! $dataStatus->needsSignIn();
        @endphp

        <div class="app-shell-head">
        {{-- The title is the day, the page's actual context; the app needs
             no name said to its only user, so on a phone the mark stands
             for it. The right side holds only things one can click. --}}
        <header class="app-header">
            <a href="{{ route('dashboard') }}" class="brand-lockup" aria-label="Hybridlog">
                <span class="brand-slash" aria-hidden="true"></span>
                <span class="brand-word">hybridlog</span>
            </a>
            <h1>{{ $surfaceTitle }}</h1>
            {{-- What the page below is standing on. Above every number it
                 qualifies. --}}
            <x-data-quality :quality="$dataQuality" :demo="$demoMode" :seeded="$isDemo" :fetching="$fetchRunning" />
            <div class="header-actions">
                {{-- No fetch button on a demo. It is the one real action in
                     this header and it cannot work there: nothing is signed
                     in to Garmin, and a button that only ever explains
                     itself is worse than no button. --}}
                @unless ($demoMode)
                <form method="POST" action="{{ route('fetch.now') }}" x-data="{ busy: false }" @submit="busy = true">
                    @csrf
                    <button type="submit" class="btn btn-ghost btn-sm" :disabled="busy" title="{{ __('Fetches the latest data from your Garmin account. Values only land there once the watch has synced with the Garmin Connect app.') }}">
                        {{-- The arrow that names the action turns while the
                             action runs: the button's own icon is the
                             spinner, so no second element appears. --}}
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" :class="busy && 'icon-spin'"><path d="M23 4v6h-6"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
                        <span class="btn-label" x-text="busy ? @js(__('Starting …')) : @js(__('Fetch from Garmin'))">{{ __('Fetch from Garmin') }}</span>
                    </button>
                </form>
                @endunless
                {{-- Account and connection fold behind one icon: the
                     header keeps a single real action, everything else
                     is one press away. The dot on the trigger carries
                     the connected state; the menu writes the word. --}}
                <div class="relative" x-data="{ open: false }" @click.outside="open = false"
                     @keydown.escape.stop="open = false; $refs.menuButton.focus()">
                    <button type="button" class="btn btn-ghost btn-sm btn-icon" x-ref="menuButton"
                            @click="open = !open" :aria-expanded="open"
                            aria-haspopup="true" aria-label="{{ __('Account and connection') }}">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                        {{-- The dot rides on the icon rather than beside it,
                             so the button keeps one shape whether or not a
                             connector is attached. Beside it, the button
                             grew a second width for the same control. --}}
                        @if ($aiConnected)
                            <span class="btn-icon-dot" aria-hidden="true"></span>
                        @endif
                    </button>
                    <div class="menu-panel" x-show="open" x-cloak @click="open = false">
                        {{-- The three connections are closed on a demo, so
                             they are not offered there either: the routes
                             still answer with the reason for anyone who
                             arrives by bookmark, but a menu that leads only
                             to "not here" is a menu of dead ends. What is
                             left is what still works. --}}
                        @unless ($demoMode)
                        <a href="{{ route('connect') }}" class="menu-item"
                           title="{{ $aiConnected ? __('Change permissions or disconnect') : __('Connect Claude to the dashboard') }}">
                            <span class="h-1.5 w-1.5 rounded-full {{ $aiConnected ? 'bg-[var(--status-linked)]' : 'bg-[var(--text-muted)]' }}" aria-hidden="true"></span>
                            {{ $aiConnected ? __('AI connected') : __('Connect AI') }}
                        </a>
                        {{-- The other connection: the AI reads the mirror,
                             this one fills it. Same dot, same wording, so
                             the two are told apart by name only. --}}
                        <a href="{{ route('connect.garmin') }}" class="menu-item"
                           title="{{ $garminConnected ? __('Sign in to Garmin again') : __('Sign in to Garmin so the fetch can run') }}">
                            <span class="h-1.5 w-1.5 rounded-full {{ $garminConnected ? 'bg-[var(--status-linked)]' : 'bg-[var(--status-critical-ink)]' }}" aria-hidden="true"></span>
                            {{ $garminConnected ? __('Garmin connected') : __('Connect Garmin') }}
                        </a>
                        {{-- No dot on this one, unlike the three above: it
                             is switched on per device, in the browser, and
                             the server cannot know the state of the one
                             reading this menu. A green dot fed by "some
                             device is subscribed" would be a light for
                             somebody else's phone. --}}
                        <a href="{{ route('connect.notifications') }}" class="menu-item"
                           title="{{ __('The morning briefing and the other notifications, per device') }}">{{ __('Notifications') }}</a>
                        @endunless
                        <a href="{{ route('profile') }}" class="menu-item">{{ __('Profile') }}</a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="menu-item">{{ __('Log out') }}</button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        {{-- Two states no strip can carry, because nothing below moves
             until somebody acts. A missing session outranks a stopped
             fetch and brings the way to sign in along: a hint that names a
             page one then has to go looking for is half an answer. A watch
             that has not synced is an ordinary gap and stays in the strip.
             None of it on the public demo, which has no watch, no session
             and no schedule to report on. --}}
        @if (! $demoMode && ($dataStatus->needsSignIn() || $dataStatus->state === 'fetch_stale'))
            <p class="app-alert" data-status="{{ $dataStatus->needsSignIn() ? 'critical' : 'warning' }}">
                {{ $dataStatus->hint }}
                @if ($dataStatus->needsSignIn())
                    <a href="{{ route('connect.garmin') }}">{{ __('Sign in to Garmin') }}</a>
                @endif
            </p>
        @endif
        </div>

        @if (session('fetch_started') || $fetchRunning)
            {{-- Polls the status endpoint every 10 s and reloads once the
                 run is over with a newer fetch_log stamp, the job's real
                 done-signal, instead of guessing with a blind timer. Only
                 once at the end: the stamp already moves per endpoint
                 mid-run, and reloading on it flickered the page. A run
                 that dies never writes that stamp, so the failure ends the
                 wait with its reason and, where signing in is the fix, the
                 way there.

                 While the run is the first-connect backfill the line
                 counts it in ("day 34 of 90"): that run spends many
                 minutes on a quarter of a year, and a static sentence
                 over that wait reads as a page that has stopped. For the
                 same reason there is no fixed give-up any more: the
                 watch waits while progress keeps arriving and calls four
                 quiet minutes a stall, out loud, without abandoning the
                 promised reload (resources/js/app.js says how it ends).

                 Shown for any running fetch, not only the one this request
                 started: the scheduled run and a fetch started from the
                 phone are just as much an answer to "why is this number
                 still yesterday's", and a page that stayed silent about
                 them looked stale for no stated reason. --}}
            @php
                // Untranslated placeholders on purpose: the poll fills
                // :done and :total in the browser as the run walks on.
                $fetchMessages = [
                    'plain' => session('fetch_started')
                        ? __('Fetch from Garmin started. The page reloads by itself once the data is in, about a minute.')
                        : __('A fetch from Garmin is running. The page reloads by itself once the data is in.'),
                    'backfillStart' => __('First fetch: getting the last :total days from Garmin. This takes a few minutes; the page reloads by itself once everything is in.'),
                    'backfillDay' => __('First fetch: day :done of :total. The page reloads by itself once everything is in.'),
                    'backfillRest' => __('First fetch: the daily values are in, now the activities and their details.'),
                    'stalled' => __('The fetch has not reported progress for a few minutes, details in data/fetch.log.'),
                ];
                // The choice message() makes, made once on the server too:
                // the first paint is honest before Alpine wakes, and stays
                // honest without JavaScript at all.
                $fetchInitialText = match (true) {
                    $fetchProgress === null || ! $fetchProgress['backfill'] => $fetchMessages['plain'],
                    $fetchProgress['done'] >= $fetchProgress['total'] => $fetchMessages['backfillRest'],
                    $fetchProgress['done'] > 0 => str_replace([':done', ':total'], [$fetchProgress['done'], $fetchProgress['total']], $fetchMessages['backfillDay']),
                    default => str_replace(':total', $fetchProgress['total'], $fetchMessages['backfillStart']),
                };
            @endphp
            <div class="mb-5 text-sm text-secondary"
                 x-data="fetchWatch('{{ route('fetch.status') }}', {{ \Illuminate\Support\Js::from($lastFetch) }}, {{ \Illuminate\Support\Js::from($fetchProgress) }}, {{ \Illuminate\Support\Js::from($fetchMessages) }})"
                 x-init="start()">
                <p x-show="!problem && !finished" x-text="message()">{{ $fetchInitialText }}</p>
                {{-- The fetch ended without writing anything new. Worth
                     saying out loud, because it is the answer to the
                     question the button was pressed for, and the reason
                     is almost always the watch rather than the fetch. --}}
                <p x-show="finished" x-cloak>{{ __('The fetch has finished. No new data had arrived at Garmin.') }}</p>
                {{-- What this run died of, in one clause, and the way
                     out as a button. The long explanation belongs to the
                     header line above; repeating it here word for word
                     read as a second, different problem. --}}
                <p x-show="problem" x-cloak class="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <span class="pill" data-status="critical">{{ __('The fetch failed') }}</span>
                    <span x-text="problem"></span>
                    <a x-show="connectUrl" x-cloak :href="connectUrl" class="btn btn-primary btn-sm" x-text="action">{{ __('Sign in to Garmin') }}</a>
                </p>
            </div>
        @elseif (session('fetch_refused'))
            {{-- The trigger turned the click down and said why, today
                 one reason: no Garmin session yet. The sentence arrives
                 ready to show, and the one fix it names gets a button.
                 Not on the public demo, where signing in is exactly what
                 the page must not offer. --}}
            <p class="mb-5 text-sm text-secondary flex flex-wrap items-center gap-x-2 gap-y-1">
                <span>{{ session('fetch_refused') }}</span>
                @unless ($demoMode)
                    <a href="{{ route('connect.garmin') }}" class="btn btn-primary btn-sm">{{ __('Sign in to Garmin') }}</a>
                @endunless
            </p>
        @elseif (session('fetch_busy'))
            <p class="mb-5 text-sm text-secondary">
                {{ __('A fetch is already running or was just started. Wait a moment, then reload.') }}
            </p>
        @endif
