/* ------------------------------------------------------------------ */
/* The freshness model, evaluated for any moment on the time axis.     */
/*                                                                      */
/* App\Garmin\MuscleFreshness is the model; this is its decay sum again  */
/* so the axis can move without a request per frame. Every constant      */
/* arrives with the data (App\Garmin\MuscleTimeline and                  */
/* BodyMap::state()), so there is no second copy of a number to drift,   */
/* and MuscleTimelineTest holds the two sums to the same result.         */
/*                                                                      */
/* Pure functions on purpose: no DOM, no Alpine, so the test can run     */
/* them in plain Node and every surface can share them.                  */
/* ------------------------------------------------------------------ */

const HOUR = 3600;

/* The sessions a reading at `t` knows about. At or past now that is all
   of them, exactly like the server: a watch set to another time zone can
   stamp a session minutes into the server's future, and it still counts.
   Before now it is what had been trained by then. */
export function knownSessions(timeline, t) {
    return t >= timeline.now ? timeline.sessions : timeline.sessions.filter((s) => s.at <= t);
}

function accumulated(timeline, zone, t) {
    const halfLife = timeline.halfLife[zone];

    return knownSessions(timeline, t).reduce((sum, session) => {
        const points = session.zones[zone];
        const hours = (t - session.anchor) / HOUR;
        if (!points || hours < -timeline.leadHours || hours > timeline.memoryHours) return sum;

        return sum + points * 0.5 ** (Math.max(0, hours) / halfLife);
    }, 0);
}

/** Load left in a zone at `t`, 0 to 100, unrounded so motion stays smooth. */
export function loadAt(timeline, zone, t) {
    return timeline.ceiling > 0
        ? 100 * Math.min(1, accumulated(timeline, zone, t) / timeline.ceiling)
        : 0;
}

/** The printed number: whole per cent, as the server prints it. */
export const freshnessOf = (load) => Math.round(100 - load);

/** Where a 0..100 load sits on the colour ramp, as 0..1; see BodyMap::rampCurve. */
export function rampPosition(scale, load) {
    const l = Math.max(0, Math.min(100, load));
    if (l <= scale.neutralBelow) return 0;

    return ((l - scale.neutralBelow) / (100 - scale.neutralBelow)) ** scale.gamma;
}

/** The ramp step a load is painted with, or null while it stays off the ramp. */
export function rampStep(scale, load) {
    if (load < scale.neutralBelow) return null;

    return Math.min(scale.steps - 1, Math.floor(rampPosition(scale, load) * scale.steps));
}

/** The same step as the CSS colour both renderings of the body resolve. */
export function fillOf(scale, load) {
    const step = rampStep(scale, load);

    return step === null ? 'var(--map-neutral)' : `var(--load-${step})`;
}

/** fresh | loaded | worked | spent, by the thresholds the server sent. */
export function bandOf(scale, freshness) {
    return Object.entries(scale.bands).find(([, from]) => freshness >= from)[0];
}

/**
 * The first moment from `t` on at which a zone is back at `freshness`,
 * if nothing else is trained. `t` itself when it already is, null when the
 * scale has no such moment.
 *
 * Past the last anchor every term of the sum shares one half-life, so the
 * whole sum decays as one exponential and the moment inverts in closed
 * form, the same argument as MuscleTimeline::freeAt().
 */
export function freeAt(timeline, zone, freshness, t) {
    const target = timeline.ceiling * (1 - freshness / 100);
    if (accumulated(timeline, zone, t) <= target) return t;
    if (target <= 0) return null;

    const lastAnchor = knownSessions(timeline, t)
        .filter((session) => session.zones[zone])
        .reduce((latest, session) => Math.max(latest, session.anchor), t);
    const left = accumulated(timeline, zone, lastAnchor);

    return left <= target
        ? lastAnchor
        : lastAnchor + timeline.halfLife[zone] * HOUR * Math.log2(left / target);
}
