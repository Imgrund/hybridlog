<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Garmin\FetchTrigger;
use App\Garmin\GarminSession;
use App\Garmin\LookPause;
use Illuminate\Console\Command;
use Throwable;

/**
 * Looks whether Garmin has a session the mirror does not, and fetches for
 * every athlete where it does.
 *
 * The fixed times walk the whole week and know nothing about when somebody
 * trains. This is what puts a session on the map, and on the phone, minutes
 * after the watch has synced it. A look costs a sign-in and two requests
 * where a run costs some forty, see has_news() in fetcher/fetch.py.
 */
class LookAtGarminCommand extends Command
{
    protected $signature = 'garmin:look';

    protected $description = 'Fetch for every athlete who has a session at Garmin that the mirror does not hold yet';

    /** Today and yesterday: a late session straddles midnight. */
    private const DAYS = 2;

    public function handle(FetchTrigger $fetch, LookPause $pause): int
    {
        foreach (GarminSession::athletes() as $athlete) {
            // Asked for each in turn, because a throttle met by the one
            // before holds for everybody after them.
            if ($pause->holds($athlete->id) || $fetch->isRunning($athlete->id)) {
                continue;
            }

            try {
                $this->call('garmin:fetch', [
                    '--tenant' => $athlete->id,
                    '--days' => self::DAYS,
                    '--only-if' => 'activity',
                ]);
            } catch (Throwable $exception) {
                // A run that hung until it was killed, which is no reason
                // for the others to wait and none to try it again at once.
                $this->error('User '.$athlete->id.': '.$exception->getMessage());
                $pause->begin($athlete->id);
            }
        }

        return self::SUCCESS;
    }
}
