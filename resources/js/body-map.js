import { bandOf, fillOf, freshnessOf, loadAt, rampPosition } from './muscle-model.js';

export const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

/* Two weeks in nine seconds: fast enough to be watched to the end, slow
   enough that two sessions on one day are two strokes. */
const PLAY_MS = 9000;
/* Without motion the same weeks are told session by session. */
const PLAY_STEP_MS = 900;

/**
 * The state every part of the body map reads: which moment is on screen,
 * what is selected, and what each zone reads at that moment. The solid,
 * the flat figures, the axis and the ledger are renderings of it and hold
 * no copy of their own, so no two of them can disagree.
 *
 * Built from BodyMap::state(). Nested components (body-stage.js,
 * body-insights.js) reach everything here through `this`.
 */
export function bodyMap({ zones, systems, statusLabels, timeline, scale, locale, words }) {
    const stamp = (options) => new Intl.DateTimeFormat(locale, { timeZone: timeline?.tz, ...options });
    const weekday = stamp({ weekday: 'short' });
    const date = stamp({ day: '2-digit', month: '2-digit' });
    const clock = stamp({ hour: '2-digit', minute: '2-digit', hourCycle: 'h23' });
    // The bare number: its unit belongs to the sentence around it.
    const hour = new Intl.DateTimeFormat('en-US', { timeZone: timeline?.tz, hour: 'numeric', hourCycle: 'h23' });
    let played = 0;

    return {
        zones,
        systems,
        statusLabels,
        timeline,
        scale,
        locale,

        /* A zone key, a finding key or null. */
        sel: null,
        /* Which reading the figure paints. Freshness decays and answers
           'what can I train tonight'; the volume windows do not decay and
           answer 'where did my training go'. */
        lens: 'freshness',
        /* Pointing at a zone anywhere lights it up everywhere. */
        lit: null,
        /* The zones one kind of session works, while a reader is looking at
           that session: an array of zone keys, or null. The insights set
           it, the figure shows those zones and lets the rest step back. */
        group: null,

        /* The moment on screen, in epoch seconds; null is now. */
        at: null,
        playing: false,
        /* The session the playback has just passed, or the one a
           notification has led to: its mark stands out and the figure
           shows where it hit. */
        struck: null,
        /* Per zone at that moment: load, ramp, fill, freshness, band. */
        readings: {},

        init() {
            this.$watch('lens', (lens) => {
                // A window of days ends now. Any other moment belongs to
                // the lens that knows one.
                if (lens === 'freshness') this.read();
                else this.toNow();
            });
            this.read();
        },

        /* ------------------------------------------------------- time */

        get t() { return this.at ?? timeline?.now ?? 0 },
        get tense() { return this.at === null ? 'now' : this.at < timeline.now ? 'past' : 'future' },

        /* Lands on now when it gets close enough: the live reading is the
           one the page prints everywhere else, and a cursor parked two
           minutes beside it would show numbers that differ by a rounding. */
        seek(t) {
            if (!timeline) return;
            this.pause();
            this.lens = 'freshness';
            this.moveTo(t);
        },
        moveTo(t) {
            const clamped = Math.max(timeline.from, Math.min(timeline.to, t));
            this.at = Math.abs(clamped - timeline.now) < 900 ? null : Math.round(clamped);
            this.read();
        },
        toNow() {
            this.pause();
            this.at = null;
            this.read();
        },

        /* Runs up to now and stays there. From wherever the reader stands
           in the past, from the start of the axis otherwise. */
        play() {
            if (!timeline || this.playing) return;
            const start = this.tense === 'past' ? this.at : timeline.from;
            this.lens = 'freshness';
            this.playing = true;
            const run = ++played;
            const alive = () => this.playing && run === played;
            const ahead = timeline.sessions.filter((s) => s.at > start && s.at <= timeline.now);

            if (reducedMotion()) {
                const step = () => {
                    if (!alive()) return;
                    const session = ahead.shift();
                    if (!session) return this.toNow();
                    this.moveTo(session.at + 60);
                    setTimeout(step, PLAY_STEP_MS);
                };
                step();

                return;
            }

            const pace = (timeline.now - timeline.from) / PLAY_MS;
            let t = start;
            let last = performance.now();
            const frame = (now) => {
                if (!alive()) return;
                t += Math.min(80, Math.max(0, now - last)) * pace;
                last = now;
                while (ahead.length && ahead[0].at <= t) this.struck = ahead.shift();
                if (t >= timeline.now) return this.toNow();
                this.moveTo(t);
                requestAnimationFrame(frame);
            };
            this.moveTo(t);
            requestAnimationFrame(frame);
        },
        pause() {
            this.playing = false;
            this.struck = null;
        },
        /* Shows where one session hit, by the id of its activity. */
        highlight(id) {
            this.struck = timeline?.sessions.findLast((session) => session.id === id) ?? null;
        },

        read() {
            this.readings = Object.fromEntries(Object.entries(zones)
                .filter(([, zone]) => zone.hasData)
                .map(([key, zone]) => {
                    const load = this.at === null ? 100 - zone.freshness : loadAt(timeline, key, this.at);
                    const freshness = freshnessOf(load);
                    const painted = this.lens === 'freshness' ? load : zone.volumeLoad[this.lens];

                    return [key, {
                        load,
                        freshness,
                        band: bandOf(scale, freshness),
                        fill: fillOf(scale, painted),
                        ramp: rampPosition(scale, painted),
                    }];
                }));
        },
        fillOf(zone) { return this.readings[zone]?.fill ?? 'var(--map-neutral)' },

        /* Two letters for a day and a clock of 24 hours, as the server writes them. */
        fmtDay: (t) => weekday.format(t * 1000).slice(0, 2),
        fmtDate(t) { return `${this.fmtDay(t)} ${date.format(t * 1000)}` },
        fmtMoment(t) { return `${this.fmtDate(t)} · ${clock.format(t * 1000)}` },
        fmtHour: (t) => Number(hour.format(t * 1000)),

        /* -------------------------------------------------- selection */

        get selSystem() { return this.sel && systems[this.sel] ? systems[this.sel] : null },
        get selZone() { return this.sel && zones[this.sel] ? zones[this.sel] : null },

        toggle(key) { this.sel = this.sel === key ? null : key; },
        /* Through the zones by load, heaviest first, at the moment shown. */
        get ranked() {
            return Object.keys(this.readings).sort((a, b) => this.weight(b) - this.weight(a));
        },
        weight(zone) {
            return this.lens === 'freshness' ? this.readings[zone].load : zones[zone].volumeLoad[this.lens];
        },
        /* From nothing down to the heaviest, or up to the lightest. */
        step(way) {
            const { ranked } = this;
            const at = ranked.indexOf(this.sel);
            this.sel = ranked.at((at < 0 ? Math.min(way, 0) : at + way) % ranked.length) ?? null;
        },
        /* What a pick shows appears with the next frame, not with the
           change: before that it has no height to go by. What it hides is
           still there until then. */
        onceLaidOut(callback) { this.$nextTick(() => requestAnimationFrame(callback)); },

        /* ------------------------------------------------------ words */

        relDays(n) {
            if (n === 0) return words.today;
            if (n === 1) return words.yesterday;

            return words.daysAgo.replace(':days', n);
        },
    };
}
