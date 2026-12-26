/* ------------------------------------------------------------------ */
/* What the model means for the next session, for any moment on the     */
/* axis. The server answers the same questions for now, in              */
/* App\Garmin\SessionOutlook and MuscleFreshness::windows(), and        */
/* MuscleTimelineTest holds the two to the same result.                 */
/*                                                                      */
/* Pure like muscle-model.js: no DOM and no Alpine, so the test can run */
/* it in plain Node.                                                    */
/* ------------------------------------------------------------------ */

import { freeAt, knownSessions, loadAt } from './muscle-model.js';

const HOUR = 3600;

/** The column of `timeline.days` a moment falls into. */
export function dayIndex(timeline, t) {
    const next = timeline.days.findIndex((day) => day > t);

    return next === -1 ? timeline.days.length - 1 : Math.max(0, next - 1);
}

/** Where a moment lies across those columns, 0 to 1. Every day is drawn equally
    wide, which the two days a year that are not 24 hours long are not. */
export function dayPosition(timeline, t) {
    const i = dayIndex(timeline, t);
    const from = timeline.days[i];
    const to = timeline.days[i + 1] ?? timeline.to;

    return (i + Math.min(1, Math.max(0, (t - from) / (to - from)))) / timeline.days.length;
}

/** The moment at a place across the columns: dayPosition() turned around. */
export function momentAt(timeline, position) {
    const { days, to } = timeline;
    const column = Math.min(0.9999, Math.max(0, position)) * days.length;
    const i = Math.floor(column);

    return days[i] + (column - i) * ((days[i + 1] ?? to) - days[i]);
}

/**
 * What a zone saw in the week up to `t`, counted like the server counts it:
 * by whole days, seven back plus the day itself. The anchors sit at 18:00, so
 * the first day counted lies 150 hours before this day's midnight; ten hours
 * of slack decide the same way in the two weeks the clocks change.
 */
export function weekAt(timeline, zone, t) {
    const since = timeline.days[dayIndex(timeline, t)] - 160 * HOUR;
    const parts = new Map();
    let volume = 0;
    let measured = 0;
    let sets = 0;
    for (const session of knownSessions(timeline, t)) {
        const points = session.zones[zone];
        if (!points || session.anchor <= since) continue;
        volume += points;
        measured += session.measured ? points : 0;
        sets += session.sets[zone] ?? 0;
        // One past midnight stands in the list once per day.
        const part = parts.get(session.id) ?? { session, points: 0 };
        parts.set(session.id, { ...part, points: part.points + points });
    }

    return {
        volume: Math.round(volume),
        // To hundredths first: that is all a weight carries, and it takes the
        // binary dust off a half before it is rounded for print.
        sets: Math.round(Math.round(sets * 100) / 10) / 10,
        measuredShare: volume > 0 ? Math.round((100 * measured) / volume) : null,
        count: parts.size,
        sessions: [...parts.values()]
            .sort((a, b) => b.points - a.points)
            .slice(0, 3)
            .map(({ session, points }) => ({ session, share: Math.round((100 * points) / volume) }))
            .filter(({ share }) => share >= 1),
    };
}

/** The last session before `t` that reached a zone and how many days lie between. */
export function lastAt(timeline, zone, t) {
    const session = knownSessions(timeline, t).filter((s) => s.zones[zone]).at(-1);
    if (!session) return null;
    const today = timeline.days[dayIndex(timeline, t)] + 18 * HOUR;

    return { session, days: Math.max(0, Math.round((today - session.anchor) / (24 * HOUR))) };
}

/**
 * What holds one kind of session back at a moment: the zone with the least
 * left in it, and when the last of its zones is free. Null for a kind none of
 * whose zones was ever measured: unknown is not ready.
 *
 * `free` maps each zone to the moment it is free, so that three surfaces
 * asking about the same moment share one evaluation.
 */
export function limitAt(zones, readings, free) {
    const known = zones.filter((zone) => readings[zone]);
    if (known.length === 0) return null;

    const zone = known.reduce((least, key) => (readings[key].freshness < readings[least].freshness ? key : least));

    return { zone, freshness: readings[zone].freshness, freeAt: Math.max(...known.map((key) => free[key])) };
}

/** Per zone the moment from `t` on at which it holds nothing back any more. */
export function freeTimes(timeline, zones, threshold, t) {
    return Object.fromEntries(zones.map((zone) => [zone, freeAt(timeline, zone, threshold, t)]));
}

/**
 * The course of one zone over the axis: a sample every few hours, and one on
 * either side of every session, because a curve that is only sampled turns the
 * jump of a stimulus into a slope.
 */
export function courseOf(timeline, zone, step = 4 * HOUR) {
    const at = new Set([timeline.now, timeline.to]);
    for (let t = timeline.from; t < timeline.to; t += step) at.add(t);
    for (const session of timeline.sessions) {
        if (!session.zones[zone] || session.at < timeline.from) continue;
        // One stamped into the server's future counts from now on.
        const from = Math.min(session.at, timeline.now);
        at.add(from - 1);
        at.add(from);
    }

    return [...at].sort((a, b) => a - b).map((t) => ({ t, load: loadAt(timeline, zone, t) }));
}
