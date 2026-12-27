<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * One row per user and companion push that reached a device: the ledger
 * that keeps the morning briefing, the evening nudge and the weekly
 * reminder to once a day and the word on a session to once per session, and
 * the freshness anchor the push feed reads. A row only ever changes in the
 * moment it is written, see once(), so there is no updated_at.
 */
class PushSend extends Model
{
    public const UPDATED_AT = null;

    public const KIND_BRIEFING = 'briefing';

    public const KIND_NUDGE = 'nudge';

    public const KIND_WEEKLY = 'weekly';

    public const KIND_SESSION = 'session';

    protected $fillable = ['user_id', 'kind', 'date', 'sent_at', 'devices', 'activity_id'];

    protected $casts = [
        'date' => 'date',
        'sent_at' => 'datetime',
        'devices' => 'integer',
        'activity_id' => 'integer',
    ];

    /** Only this user's sends; every read goes through it. */
    public function scopeFor(Builder $query, User $user): Builder
    {
        return $query->where('user_id', $user->id);
    }

    /** The user's row of a kind today, which is also "already sent?". */
    public static function sentToday(string $kind, User $user): ?self
    {
        return static::query()->for($user)
            ->where('kind', $kind)->whereDate('date', now()->toDateString())->first();
    }

    /**
     * Rings for this kind of push at most once, which is once a day or, for
     * word of a session, once per session. Returns how many devices took it.
     *
     * The row is written before the phone rings rather than after it: the
     * phone asks the feed what to say within moments, and two runs that end
     * together must not ring twice. A ring that reached no device takes its
     * row back, so the next run tries again; one that broke off leaves it,
     * because a push too few is easier to live with than one that repeats.
     *
     * @param  callable(): int  $ring
     * @param  list<int|null>  $activityIds
     */
    public static function once(string $kind, User $user, callable $ring, array $activityIds = [null]): int
    {
        $now = now();

        $booked = static::query()->toBase()->insertOrIgnoreReturning(array_map(fn (?int $activityId): array => [
            'user_id' => $user->id,
            'kind' => $kind,
            'date' => $now->toDateString(),
            'sent_at' => $now,
            'devices' => 0,
            'activity_id' => $activityId,
            'created_at' => $now,
        ], $activityIds), ['id']);

        if ($booked->isEmpty()) {
            return 0;
        }

        $devices = $ring();
        $rows = static::query()->whereKey($booked->pluck('id'));
        $devices > 0 ? $rows->update(['devices' => $devices]) : $rows->delete();

        return $devices;
    }

    /**
     * What the newest word on a session was about, if it went out since then.
     *
     * @return Collection<int, self>
     */
    public static function latestSessions(User $user, CarbonInterface $since): Collection
    {
        $sends = static::query()->for($user)
            ->where('kind', self::KIND_SESSION)
            ->where('sent_at', '>=', $since)
            ->orderByDesc('sent_at')
            ->get();

        return $sends->where('sent_at', $sends->first()?->sent_at);
    }
}
