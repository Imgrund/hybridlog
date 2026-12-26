<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AthleteProfile;
use App\Models\User;
use App\View\Dashboard\ChartBundle;
use App\View\Dashboard\LoadArea;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * The load tab is drawn on the server and pointed at in the browser. Every
 * card says what it says about one day, so the figures behind the cursor
 * have to line up day by day, and for today they have to read exactly like
 * the ones the page was printed with.
 */
class LoadAreaTest extends TestCase
{
    use RefreshDatabase;

    private const DAYS = 45;

    /**
     * Six weeks of a training log: a run, a lifting session and a circuit in
     * turn on every other day, loads high enough to need a thousands
     * separator, and one night below the band.
     */
    private function seedLog(?User $for = null, float $load = 210.4): void
    {
        $dates = array_map(fn (int $ago): string => now()->subDays($ago)->toDateString(), range(self::DAYS - 1, 0));
        $kinds = ['running', 'strength_training', 'hiit'];

        $this->seedMirror('days', array_map(fn (string $date, int $i): array => [
            'date' => $date, 'steps' => 8000, 'resting_hr' => 48 + $i % 4,
            'intensity_moderate_min' => 130, 'intensity_vigorous_min' => 40,
        ], $dates, array_keys($dates)), $for);
        $this->seedMirror('hrv', array_map(fn (string $date, int $i): array => [
            'date' => $date, 'last_night_avg' => $i === self::DAYS - 3 ? 41 : 60 + $i % 5, 'weekly_avg' => 61,
            'baseline_balanced_low' => 50, 'baseline_balanced_upper' => 70,
        ], $dates, array_keys($dates)), $for);

        $trained = array_filter($dates, fn (int $i): bool => $i % 2 === 0, ARRAY_FILTER_USE_KEY);
        $this->seedMirror('activities', array_map(fn (string $date, int $i): array => [
            'id' => $i + 1, 'date' => $date, 'start_local' => $date.'T17:00:00.0', 'type_key' => $kinds[$i / 2 % 3],
            'name' => 'Session - No. '.$i, 'duration_s' => 3300.0, 'avg_hr' => 141, 'training_load' => $load * 3 + $i,
            'aerobic_te' => 3.4, 'anaerobic_te' => 1.2,
        ], $trained, array_keys($trained)), $for);

        $lifted = array_filter(array_keys($trained), fn (int $i): bool => $i / 2 % 3 === 1);
        $this->seedMirror('strength_sets', array_merge(...array_map(fn (int $i): array => [
            ['activity_id' => $i + 1, 'set_index' => 0, 'exercise_category' => 'SQUAT', 'set_type' => 'ACTIVE', 'reps' => 5, 'weight_g' => 82_500.0 + $i * 100],
            ['activity_id' => $i + 1, 'set_index' => 1, 'exercise_category' => 'UNKNOWN', 'set_type' => 'ACTIVE', 'reps' => 12, 'weight_g' => null],
        ], array_values($lifted))), $for);
    }

    private function page(): DOMXPath
    {
        $document = new DOMDocument;
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"?>'.$this->actingAs($this->athlete())->get('/')->assertOk()->getContent());
        libxml_clear_errors();

        return new DOMXPath($document);
    }

    /** What the page hands its scripts. */
    private function payload(DOMXPath $page): array
    {
        preg_match('/window\.__DASH__\s*=\s*(.+);/', $page->query('//script[contains(., "__DASH__")]')->item(0)->textContent, $match);

        return json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_every_window_answers_with_all_cards_and_one_figure_per_day_and_series(): void
    {
        $this->seedLog();

        foreach (ChartBundle::RANGES as $range) {
            $answer = $this->actingAs($this->athlete())->getJson('/api/dashboard/charts?days='.$range)->assertOk()->json();

            $this->assertSame(LoadArea::CARDS, array_keys($answer['cards']));
            foreach ($answer['cards'] as $name => $html) {
                $this->assertStringContainsString('data-card="'.$name.'"', $html);
            }
            $this->assertStringContainsString('data-days="'.min($range, self::DAYS).'"', $answer['cards']['form']);

            // Newest first, and as far back as the calendar goes: a day has
            // the same index in every series, or a card would speak about
            // another day than the one beside it.
            $cursor = $answer['cursor'];
            $this->assertSame(LoadArea::dayName(now()->toDateString()), $cursor['names'][0]);
            foreach (['ratio', 'acute', 'chronic', 'fitness', 'fatigue', 'form', 'night', 'mean', 'rhr', 'status', 'names'] as $series) {
                $this->assertCount(self::DAYS, $cursor[$series], $series.' over '.$range.' days');
            }
            $this->assertSame(41, (int) $cursor['night'][2]);
        }

        $this->getJson('/api/dashboard/charts?days=14')->assertStatus(422);
    }

    public function test_the_page_opens_on_the_window_its_switch_announces(): void
    {
        // Past 30 days, short of the usual 90.
        $this->seedLog();

        $page = $this->page();

        $this->assertSame(30, $this->payload($page)['range']);
        $this->assertSame('30', $page->evaluate('string(//*[@data-card="form"]//*[@role="slider"]/@data-days)'));
    }

    public function test_two_accounts_on_one_fetch_stamp_never_see_each_other(): void
    {
        // The model is cached everywhere but in tests.
        $this->app->detectEnvironment(fn (): string => 'local');
        $other = User::factory()->create();
        $this->seedLog(load: 210.4);
        $this->seedLog($other, load: 50.0);

        $of = fn (User $user): array => $this->actingAs($user)->getJson('/api/dashboard/charts?days=30')->assertOk()->json('cursor.fitness');

        $mine = $of($this->athlete());
        $this->assertNotSame($mine, $of($other));
        $this->assertSame($mine, $of($this->athlete()));
    }

    /** Names come from the watch and reach the page in its markup and in its script. */
    public function test_the_name_of_a_session_stays_text(): void
    {
        $name = '</script><img src=x>';
        $this->seedMirror('activities', [
            ['id' => 1, 'date' => now()->toDateString(), 'type_key' => 'yoga', 'name' => $name, 'training_load' => 20.0],
            ['id' => 2, 'date' => now()->toDateString(), 'type_key' => 'strength_training', 'name' => 'Lifting - '.$name, 'training_load' => 40.0],
        ]);

        $page = $this->actingAs($this->athlete())->get('/')->assertOk()->getContent();
        $cards = implode('', $this->getJson('/api/dashboard/charts?days=30')->assertOk()->json('cards'));

        foreach ([$page, $cards] as $markup) {
            $this->assertStringContainsString(e($name), $markup);
            $this->assertStringNotContainsString('<img src=x', $markup);
        }
    }

    public function test_an_account_without_data_and_one_in_its_first_week_have_a_page(): void
    {
        $page = $this->page();
        $this->assertSame(0, $page->query('//*[@data-load]')->length);
        $this->assertStringContainsString('no data', $page->query('//*[@id="panel-belastung"]')->item(0)->textContent);

        $this->seedMirror('activities', [[
            'id' => 1, 'date' => now()->subDays(2)->toDateString(), 'start_local' => now()->subDays(2)->toDateString().'T17:00:00.0',
            'type_key' => 'running', 'duration_s' => 1800.0, 'training_load' => 80.0, 'aerobic_te' => 2.4, 'anaerobic_te' => 0.0,
        ]]);

        $page = $this->page();
        $this->assertSame('3', $page->evaluate('string(//*[@data-card="form"]//*[@role="slider"]/@data-days)'));
        // Four weeks make a ratio; three days are not extrapolated to one.
        $this->assertSame('–', $page->evaluate('string(//*[@data-at="ratio"])'));
        // The days before the log are no days of rest.
        $this->assertSame(3, $page->query('//*[@data-card="calendar"]//td[@data-ago]')->length);
    }

    /** Runs a line of script against the module the page speaks through. */
    private function inTheBrowser(string $script, array $input): array
    {
        $node = (new ExecutableFinder)->find('node');
        if ($node === null) {
            $this->markTestSkipped('Node is what runs the other half of this comparison.');
        }
        $module = 'file://'.resource_path('js/load-readouts.js');
        $process = new Process([$node, '--input-type=module', '-e', <<<JS
            import { readFileSync } from 'node:fs';
            import { dayOf, figures, readouts, weekOf } from '{$module}';
            const { locale, cursor, words, asked } = JSON.parse(readFileSync(0, 'utf8'));
            console.log(JSON.stringify({$script}));
            JS]);
        $process->setInput(json_encode($input));
        $process->mustRun();

        return json_decode($process->getOutput(), true);
    }

    /** @return list<array{string}> */
    public static function languages(): array
    {
        return [['en'], ['de']];
    }

    #[DataProvider('languages')]
    public function test_the_browser_words_today_exactly_as_the_page_was_printed(string $locale): void
    {
        AthleteProfile::for($this->athlete())->update(['locale' => $locale]);
        $this->seedLog();

        $page = $this->page();
        $printed = [];
        foreach ($page->query('//*[@data-load]//*[@data-at]') as $readout) {
            /** @var DOMElement $readout */
            $printed[$readout->getAttribute('data-at')] = trim($readout->textContent);
        }
        // Printed for today in other words ("today", ", running"), and the
        // lists, which carry shapes.
        $printed = array_diff_key($printed, array_flip(['day', 'week', 'stamp', 'kinds', 'sessions', 'effects']));

        $said = $this->inTheBrowser('asked.map(([at, row]) => readouts(figures(locale), words)[at](0, cursor, row))', [
            'locale' => $locale,
            'asked' => array_map(fn (string $at): array => explode(':', $at), array_keys($printed)),
        ] + $this->payload($page));

        $this->assertSame($printed, array_combine(array_keys($printed), $said));
        $this->assertMatchesRegularExpression($locale === 'de' ? '/^\d\.\d{3}$/' : '/^\d,\d{3}$/', $printed['acute'], 'no figure with a thousands separator was compared');
    }

    public function test_a_day_lies_in_the_same_week_for_the_browser_as_for_the_server(): void
    {
        $this->seedLog();

        // On every weekday the page may be opened on.
        foreach (range(0, 6) as $weekday) {
            $this->travelTo(now()->startOfWeek()->addDays($weekday)->setTime(12, 0));
            $week = fn (int $ago): int => (int) now()->subDays($ago)->startOfWeek()->diffInWeeks(now()->startOfWeek());
            $ago = range(0, 40);

            $said = $this->inTheBrowser('{ weeks: asked.map((ago) => weekOf(ago, cursor)), days: [0, 1, 2, 3].map((week) => dayOf(week, cursor)) }', [
                'asked' => $ago, 'cursor' => ['weekday' => now()->dayOfWeekIso - 1],
            ]);

            $this->assertSame(array_map($week, $ago), $said['weeks']);
            // A week is asked about by its Sunday, the running one by today.
            $this->assertSame([0, $weekday + 1, $weekday + 8, $weekday + 15], $said['days']);
        }
    }
}
