<?php

declare(strict_types=1);

namespace App\Garmin;

use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who has signed in to Garmin at all.
 *
 * The session rows live in garmin_private.garmin_session, written by the
 * fetcher's login and readable by no tenant's reader role. The scheduled
 * runs ask that table for everybody in turn, and whatever starts a fetch
 * on one athlete's behalf asks it for that one first.
 *
 * A missing session is a state, not a failure: every installation is in
 * it until its first sign-in, and a Quickstart walking through on seeded
 * data stays in it deliberately. Whatever turns a fetch down because of
 * it says so by name, which is what keeps that state out of failed_jobs.
 */
class GarminSession
{
    /**
     * Whether this athlete has a stored Garmin session to fetch with.
     */
    public static function exists(int $tenant): bool
    {
        $connection = self::connection();

        return self::hasTable($connection)
            && $connection->table('garmin_private.garmin_session')->where('id', $tenant)->exists();
    }

    /**
     * Everybody with a stored session, oldest account first.
     *
     * A session is what makes a fetch possible at all, so the list comes
     * from there rather than from the users table. Intersected with it all
     * the same: a session row outlives the account it belonged to, and
     * fetching for an id nobody holds would quietly rebuild a deleted
     * athlete's schema.
     *
     * @return Collection<int, User>
     */
    public static function athletes(): Collection
    {
        $connection = self::connection();

        return User::query()
            ->whereKey(self::hasTable($connection)
                ? $connection->table('garmin_private.garmin_session')->pluck('id')
                : [])
            ->orderBy('id')
            ->get();
    }

    /**
     * One schema over from every mirror, so no tenant's reader may see it:
     * read as the login role.
     */
    private static function connection(): Connection
    {
        Mirror::unpin();

        return DB::connection('garmin');
    }

    /**
     * The table arrives with the first provisioned mirror
     * (fetcher/schema.sql carries it), so on an installation where nothing
     * has been provisioned yet the honest answer is already "nobody", not
     * a relation-does-not-exist error.
     */
    private static function hasTable(Connection $connection): bool
    {
        return (bool) $connection->selectOne(
            "select to_regclass('garmin_private.garmin_session') is not null as found"
        )?->found;
    }

    /**
     * The sentence shown wherever that absence turns something down.
     *
     * Word for word the hint DataStatus gives the not_connected state, so
     * the header line, the refusal flash and the MCP answer tell one
     * story and share one translation.
     */
    public static function notConnectedHint(): string
    {
        return __('This installation is not connected to Garmin yet. Sign in to Garmin once on the connection page, then the fetch can run.');
    }
}
