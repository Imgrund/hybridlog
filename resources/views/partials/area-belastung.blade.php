        {{-- =============================================== training --}}
        {{-- One answer, one lead chart, two cards beside it and three compact
             ones. All of them speak about the same day: pointing at one
             anywhere moves every card there (resources/js/charts.js). Printed
             here is today, which is also what a page without scripts keeps. --}}
        <section id="panel-belastung" role="tabpanel" aria-labelledby="tab-belastung"
                 tabindex="0" x-show="active === 'belastung'" x-cloak>
            @if ($load === null)
                @include('partials.load.empty')
            @else
                <div class="load" data-load>
                    @foreach (App\View\Dashboard\LoadArea::CARDS as $card)
                        @include('partials.load.'.$card, ['area' => $load])
                    @endforeach
                </div>
            @endif
        </section>
