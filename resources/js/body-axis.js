import { knownSessions, loadAt } from './muscle-model.js';

/* ------------------------------------------------------------------ */
/* The time axis under the figure.                                     */
/*                                                                      */
/* It owns no moment: it reads and moves the one in body-map.js, so the  */
/* body, the ledger and the axis cannot stand at different times.        */
/* ------------------------------------------------------------------ */

const HOUR = 3600;
const DAY = 24 * HOUR;
/* A finger lands within half a day column of the mark it means. */
const NEAR = 14;
/* The curve is drawn from one reading every two hours. */
const GRAIN = 2 * HOUR;

export function bodyAxis(words) {
    let from = null;
    let wanted = null;
    let queued = false;
    const curves = new Map();

    return {
        share(t) {
            const { from: start, to } = this.timeline;

            return 100 * (t - start) / (to - start);
        },
        sessionWords(session) {
            return session.minutes ? `${session.label} ${words.minutes.replace(':minutes', session.minutes)}` : session.label;
        },
        get lastSession() {
            return this.timeline ? knownSessions(this.timeline, this.t).at(-1) ?? null : null;
        },
        /* With its day, unless that is the day on screen: on a Monday without
           training the run of Friday would read as Monday's. */
        get lastWords() {
            const session = this.lastSession;
            if (!session) return '';
            const today = this.fmtDate(session.at) === this.fmtDate(this.t);
            const day = this.t - session.at < 6 * DAY ? this.fmtDay(session.at) : this.fmtDate(session.at);

            return (today ? '' : day + ' ') + this.sessionWords(session);
        },
        get spoken() {
            return [this.fmtMoment(this.t), this.lastWords].filter(Boolean).join(', ');
        },

        /* With a zone open its own load, on the scale of the legend; without
           one the sum over the body, against its own peak: it says when the
           weeks were heavy, not how heavy a muscle was. */
        get curve() {
            if (!this.timeline) return { line: '', area: '' };
            const zone = this.readings[this.sel] ? this.sel : null;
            if (!curves.has(zone)) curves.set(zone, this.drawCurve(zone));

            return curves.get(zone);
        },
        drawCurve(zone) {
            const { from: start, now, to } = this.timeline;
            const names = zone ? [zone] : Object.keys(this.readings);
            const times = [];
            for (let t = start; t < to; t += GRAIN) times.push(t);
            // A session is an edge, not a slope between two samples.
            knownSessions(this.timeline, now).forEach((s) => { if (s.at > start) times.push(s.at - 1, Math.min(s.at, now)); });
            times.push(now, to);
            const loads = times.sort((a, b) => a - b)
                .map((t) => [t, names.reduce((sum, name) => sum + loadAt(this.timeline, name, t), 0)]);
            const peak = zone ? 100 : Math.max(1, ...loads.map(([, load]) => load)) / 0.62;
            const line = 'M' + loads.map(([t, load]) => `${(this.share(t) * 10).toFixed(1)} ${(100 - 100 * load / peak).toFixed(1)}`).join('L');

            return { line, area: `${line}L1000 100L0 100Z` };
        },

        get windowStyle() {
            const start = Math.max(this.timeline.from, this.timeline.now - Number(this.lens) * DAY);

            return { left: this.share(start) + '%', width: this.share(this.timeline.now) - this.share(start) + '%' };
        },

        /* ---------------------------------------------------- by hand */
        timeUnder(event) {
            const box = this.$refs.track.getBoundingClientRect();
            const share = Math.max(0, Math.min(1, (event.clientX - box.left) / box.width));

            return this.timeline.from + share * (this.timeline.to - this.timeline.from);
        },
        scrubStart(event) {
            if (event.button > 0) return;
            this.$refs.track.setPointerCapture(event.pointerId);
            from = { x: event.clientX, moved: false };
            if (event.pointerType === 'mouse') this.scrub(this.timeUnder(event));
        },
        scrubMove(event) {
            if (!from) return;
            from.moved ||= Math.abs(event.clientX - from.x) > 4;
            if (from.moved) this.scrub(this.timeUnder(event));
        },
        scrubEnd(event) {
            if (!from) return;
            if (event.type === 'pointerup' && !from.moved) this.jump(this.timeUnder(event));
            from = null;
        },
        /* One move per frame, however often the finger reports. */
        scrub(t) {
            wanted = t;
            if (queued) return;
            queued = true;
            requestAnimationFrame(() => {
                queued = false;
                this.seek(wanted);
            });
        },
        /* A tap means the session it lands on, seen from its end. */
        jump(t) {
            const reach = NEAR * (this.timeline.to - this.timeline.from) / this.$refs.track.clientWidth;
            const nearest = this.timeline.sessions
                .filter((s) => s.at >= this.timeline.from && Math.abs(s.at - t) < reach)
                .sort((a, b) => Math.abs(a.at - t) - Math.abs(b.at - t))[0];
            this.seek(nearest ? Math.min(this.timeline.now, this.endOf(nearest)) : t);
        },
        endOf: (session) => session.at + (session.minutes ?? 0) * 60 + 60,

        stepTime(event) {
            const { from: start, to } = this.timeline;
            const steps = { ArrowLeft: -HOUR, ArrowDown: -HOUR, ArrowRight: HOUR, ArrowUp: HOUR, PageDown: -DAY, PageUp: DAY };
            const goal = event.key === 'Home' ? start : event.key === 'End' ? to
                : steps[event.key] ? this.t + steps[event.key] : null;
            if (goal === null) return;
            event.preventDefault();
            // An hour is less than what counts as being back at now, so a
            // step away from now has to clear it.
            this.seek(goal);
        },
    };
}
