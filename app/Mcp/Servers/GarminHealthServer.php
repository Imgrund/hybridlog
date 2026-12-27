<?php

declare(strict_types=1);

namespace App\Mcp\Servers;

use App\Mcp\Prompts\WeeklyReportPrompt;
use App\Mcp\Resources\BodyMapApp;
use App\Mcp\Tools\DeleteSymptomTool;
use App\Mcp\Tools\DescribeSchemaTool;
use App\Mcp\Tools\GetActivityDetailTool;
use App\Mcp\Tools\GetHealthSummaryTool;
use App\Mcp\Tools\GetInsightsTool;
use App\Mcp\Tools\GetMuscleMapTool;
use App\Mcp\Tools\GetNewSessionsTool;
use App\Mcp\Tools\GetRaceSplitsTool;
use App\Mcp\Tools\GetStrengthProgressTool;
use App\Mcp\Tools\GetTrainingLoadTool;
use App\Mcp\Tools\GiveFeedbackTool;
use App\Mcp\Tools\LogSymptomTool;
use App\Mcp\Tools\QueryHealthDataTool;
use App\Mcp\Tools\RefreshDataTool;
use App\Models\ConnectorGuideline;
use App\Tenancy\ActingUser;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use Laravel\Mcp\Server\ServerContext;
use Throwable;

#[Name('Garmin Health')]
#[Version('1.0.0')]
class GarminHealthServer extends Server
{
    /**
     * The static half of the instructions. Deliberately a constant and not
     * the #[Instructions] attribute: the attribute would win over the
     * property, and the property is where createContext() puts the
     * guidelines the athlete taught the connector via give-feedback-tool.
     *
     * Short on purpose. Claude Code cuts instructions off at 4,096
     * characters, and what every tool does is already in its description.
     */
    private const BASE_INSTRUCTIONS = 'Training and recovery data of one athlete per connection: whoever connected this chat is the '.
        'athlete every answer is about. Their sport and goals show in the data and in their standing '.
        'guidelines. The source is a PostgreSQL mirror of Garmin Connect, 90 days and more, growing '.
        'daily. The dashboard shows the body map and the training load; every analysis beyond that '.
        "lives in this chat.\n\n".
        'Domain: type_key `hiit` is anything at high intensity in circuits, a CrossFit WOD as often as '.
        'not. Garmin logs almost no weights for circuit work, so judge strength volume there by '.
        'training_load, not tonnage. Weights are in grams (weight_g), durations in seconds, dates are '.
        "text 'YYYY-MM-DD'.\n\n".
        'Which tool: get-health-summary-tool for the current picture; get-new-sessions-tool after a '.
        'workout and for every recurring check; get-muscle-map-tool for freshness, weekly volume and '.
        '"what should I train today"; get-training-load-tool for CTL/ATL/TSB and the acute:chronic '.
        'ratio; get-insights-tool for "how am I doing": the app\'s own verdict per body system, with the '.
        'recommendation the athlete read this morning; get-strength-progress-tool for "am I getting '.
        'stronger"; get-race-splits-tool for one session lap by lap, running apart from station work; '.
        'get-activity-detail-tool for one session in depth. These return the numbers the dashboard '.
        'shows, so never rebuild freshness, load, zones or thresholds in SQL. query-health-data-tool '.
        '(one SELECT) is for everything else, after describe-schema-tool once per conversation. What no '.
        'column answers is often still in raw_payload, Garmin\'s untouched answer per day and endpoint '.
        "as jsonb. Write jsonb_exists(payload, 'key'), never payload ? 'key'.\n\n".
        'Questions about now: when last_fetch predates the latest workout, call refresh-data-tool '.
        'first, again while it says still_running, then re-query and answer. Never end your turn by '.
        "asking the user to report back once data is syncing.\n\n".
        'Data trust: when data_status is not_connected, auth_broken or fetch_stale, tell the user its '.
        'hint BEFORE reasoning over current values. The first two are fixed only by the user signing in '.
        'to Garmin on the dashboard: give them sign_in_url as a link; you can neither sign in for them '.
        'nor accept their password. fetch_stale: try refresh-data-tool. watch_stale matters for '.
        "questions about now only: the watch has to sync with the Garmin Connect app first.\n\n".
        'Symptoms: log one (log-symptom-tool) ONLY when the user mentions it unprompted, confirm in one '.
        'sentence, move on. NEVER ask how they feel or whether something hurts. Corrections go through '.
        "delete-symptom-tool.\n\n".
        'Feedback on how you should behave (tone, format, defaults): confirm in one sentence what you '.
        'will store, then call give-feedback-tool. It becomes a standing guideline from the next '.
        'conversation on; retire_guideline_id takes one back. Store only what the user actually voiced.';

    /**
     * Every tool on the first tools/list page. The package paginates at 15
     * by default, and a client that never follows nextCursor would see the
     * later tools simply not exist.
     */
    public int $defaultPaginationLength = 50;

    protected array $tools = [
        DescribeSchemaTool::class,
        GetHealthSummaryTool::class,
        GetNewSessionsTool::class,
        GetInsightsTool::class,
        GetMuscleMapTool::class,
        GetTrainingLoadTool::class,
        GetStrengthProgressTool::class,
        GetRaceSplitsTool::class,
        GetActivityDetailTool::class,
        QueryHealthDataTool::class,
        RefreshDataTool::class,
        LogSymptomTool::class,
        DeleteSymptomTool::class,
        GiveFeedbackTool::class,
    ];

    protected array $resources = [
        BodyMapApp::class,
    ];

    protected array $prompts = [
        WeeklyReportPrompt::class,
    ];

    /**
     * Instructions are assembled per handshake, so a guideline saved in one
     * conversation shapes the next without a deploy. They come first: a
     * client that cuts instructions off must not cut off what the athlete
     * asked for. They are a nice-to-have on top of working tools, which is
     * why a mirror or app database that cannot answer right now costs only
     * the guideline block, never the handshake itself.
     */
    public function createContext(): ServerContext
    {
        try {
            $this->instructions = ConnectorGuideline::instructionsBlock(ActingUser::get())
                .self::BASE_INSTRUCTIONS;
        } catch (Throwable) {
            $this->instructions = self::BASE_INSTRUCTIONS;
        }

        return parent::createContext();
    }
}
