<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Garmin\GarminData;
use App\Garmin\MuscleFreshness;
use App\Garmin\MuscleTimeline;
use App\Mcp\Concerns\AnswersInLocale;
use App\Mcp\Concerns\ChecksConnectorPermissions;
use App\Mcp\Concerns\NamesReadyHours;
use App\Mcp\LoggedTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Carbon;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description(
    'What has arrived since the last look, in one call: every session newer than the after_id you '.
    'pass, each with its numbers, the muscles it loaded and the hour each is ready again, plus '.
    'when the watch last uploaded and what the muscles are ready for now. Use it right after a '.
    'workout, and for a check that runs on a schedule: remember newest_id, pass it as after_id '.
    'next time, and an empty sessions list means there is nothing to say. Without after_id it '.
    'returns the sessions of the last 24 hours.'
)]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class GetNewSessionsTool extends LoggedTool
{
    use AnswersInLocale;
    use ChecksConnectorPermissions;
    use NamesReadyHours;

    /** How far back after_id reaches; older sessions are query-health-data-tool's. */
    private const DAYS = 14;

    public function schema(JsonSchema $schema): array
    {
        return [
            'after_id' => $schema->integer()
                ->description('newest_id of your last call. Sessions Garmin has numbered since then are returned, up to '.self::DAYS.' days back.'),
            'locale' => $this->localeField($schema),
        ];
    }

    public function execute(Request $request, GarminData $garmin, MuscleFreshness $model): Response
    {
        if ($deny = $this->denyUnless($this->settings()->share_health_data, 'share_health_data')) {
            return $deny;
        }

        $afterId = $request->validate(['after_id' => ['nullable', 'integer', 'min:0']])['after_id'] ?? null;

        $activities = $garmin->activities(self::DAYS);
        $new = $activities->filter(fn (object $a): bool => $afterId === null
            ? Carbon::parse($a->start_local)->gte(now()->subDay())
            : $a->id > $afterId);
        $freshness = $model->today($garmin);

        return $this->inLocale($request, fn (): Response => Response::json(array_filter([
            'newest_id' => max($activities->max('id'), $afterId),
            'sessions' => $new->map(fn (object $a): array => $this->session($a, $freshness))->values()->all(),
            'ready_for' => $freshness['hasData'] ? $this->readyFor($freshness['zones'], $freshness['timeline']) : null,
            'checked_at' => $garmin->lastLook(),
            'last_fetch' => $garmin->latestFetch(),
            'data_status' => $garmin->dataStatus()->toMcpArray(),
        ], fn ($v) => $v !== null)));
    }

    /** @return array<string, mixed> */
    private function session(object $activity, array $freshness): array
    {
        $start = Carbon::parse($activity->start_local);

        return array_filter([
            'id' => (int) $activity->id,
            'type_key' => $activity->type_key,
            'name' => $activity->name,
            'start_local' => $activity->start_local,
            'end_local' => $start->copy()->addSeconds((int) $activity->duration_s)->toDateTimeString(),
            'duration_min' => $activity->duration_s === null ? null : (int) round($activity->duration_s / 60),
            'distance_km' => $activity->distance_m ? round($activity->distance_m / 1000, 2) : null,
            'avg_hr' => $activity->avg_hr,
            'max_hr' => $activity->max_hr,
            'training_load' => $activity->training_load === null ? null : (int) round($activity->training_load),
            'aerobic_te' => $activity->aerobic_te,
            'anaerobic_te' => $activity->anaerobic_te,
            'muscles' => $this->muscles((int) $activity->id, $freshness),
        ], fn ($v) => $v !== null);
    }

    /**
     * The zones it loaded, the hardest hit first. Null for a session that
     * loads none, such as a walk.
     *
     * @return list<array<string, mixed>>|null
     */
    private function muscles(int $id, array $freshness): ?array
    {
        ['zones' => $zones, 'timeline' => $timeline] = $freshness;
        $load = $timeline === null ? [] : MuscleTimeline::loadOf(MuscleTimeline::sessionsOf($timeline, [$id]));

        if ($load === []) {
            return null;
        }

        $total = array_sum($load);

        return collect($load)->map(fn (float $points, string $zone): array => array_filter([
            'zone' => $zone,
            'label' => MuscleFreshness::zoneLabels()[$zone],
            'share_pct' => (int) round(100 * $points / $total),
            'freshness' => $zones[$zone]['freshness'],
            'recovers_at' => $this->hour($timeline, MuscleTimeline::freeAt(
                $timeline, $zone, MuscleFreshness::FREE_FROM, $timeline['now'],
            )),
        ], fn ($v) => $v !== null))->values()->all();
    }
}
