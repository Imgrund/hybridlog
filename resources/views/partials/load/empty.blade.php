{{-- Nothing mirrored yet: what this tab will hold, by name, instead of seven
     empty charts. --}}
<section class="card insight" aria-labelledby="load-empty">
    <div class="card-head">
        <h2 class="card-name" id="load-empty">{{ __('Training load') }}</h2>
        <p class="card-figure">{{ __('no data') }}</p>
    </div>
    <dl class="facts">
        <div><dt>{{ __('First session') }}</dt><dd>{{ __('Load and calendar') }}</dd></div>
        <div><dt>{{ __('After :count days', ['count' => App\Garmin\TrainingLoad::CHRONIC_DAYS]) }}</dt><dd>{{ __('Load ratio') }}</dd></div>
        <div><dt>{{ __('After :count days', ['count' => (int) App\Garmin\TrainingLoad::CTL_TC]) }}</dt><dd>{{ __('Fitness, fatigue, form') }}</dd></div>
    </dl>
</section>
