        {{-- ================================================ body map --}}
        <section id="panel-koerperkarte" role="tabpanel" aria-labelledby="tab-koerperkarte"
                 tabindex="0" x-show="active === 'koerperkarte'" x-cloak>
            <x-body-map :freshness="$freshness" :systems="$systems"
                        :volume-ceiling="$volumeCeiling" :symptoms="$symptomZones"
                        :beat="$heartbeat" :timeline="$muscleTimeline" />
        </section>
