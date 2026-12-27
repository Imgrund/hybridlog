import { bodyAxis } from './body-axis.js';
import { createCallouts } from './body-callouts.js';
import { reducedMotion } from './body-map.js';
import { tabsEnd } from './body-page.js';
import { compose } from './compose.js';
import { freeAt } from './muscle-model.js';

/* ------------------------------------------------------------------ */
/* The stage: the figure, its labels and the time axis.                */
/*                                                                      */
/* The solid is a second rendering of a state the flat map already      */
/* holds, loaded once the page has painted and never from the main       */
/* bundle. Everything that cannot run it keeps the flat map, which is     */
/* why this component may fail quietly: it switches nothing on until the  */
/* module is actually there.                                             */
/* ------------------------------------------------------------------ */

const VIEW_KEY = 'bodymap.view';
const TURNED_KEY = 'bodymap.turned';
const CLOSEST = 3.4;

/* Private windows may refuse storage; a choice nobody can keep is still a
   choice for this visit. */
const remembered = (key) => { try { return localStorage.getItem(key); } catch { return null; } };
const remember = (key, value) => { try { localStorage.setItem(key, value); } catch { /* see above */ } };

const canDraw = () => {
    try {
        return Boolean(document.createElement('canvas').getContext('webgl2'));
    } catch {
        return false;
    }
};
const whenIdle = (run) => (window.requestIdleCallback ? requestIdleCallback(run, { timeout: 1500 }) : setTimeout(run, 250));
const counted = (n, [one, many]) => (n === 1 ? one : many.replace(/:\w+/, n));

export function body3d(words) {
    // Viewer and labels live in the closure, not on the component: Alpine
    // would make both deeply reactive, and a proxied renderer is both
    // pointless and slow.
    let viewer = null;
    let callouts = null;
    let view = null;
    let covering = null;
    // How much of it the camera was last framed for.
    let covered = 0;
    let losses = 0;
    // The pick the page was last moved for.
    let raised = null;

    return compose(bodyAxis(words), {
        /* The reader's choice, and whether this browser can follow it. */
        solid: false,
        offered: false,
        loading: false,
        progress: 0,
        ready: false,
        quarter: 0,
        nearness: 1,
        /* Somebody who has turned the body once needs no hint that it turns. */
        turned: remembered(TURNED_KEY) !== null,
        /* What a detail written over the stage leaves of it for the pick;
           null where the detail stands beside it. */
        clearing: null,

        init() {
            this.offered = canDraw();
            const kept = remembered(VIEW_KEY);
            // Somebody who asked for less data gets the solid by asking.
            this.solid = this.offered && kept !== 'flat' && (kept === '3d' || !navigator.connection?.saveData);
            callouts = createCallouts(this.$refs.view, this.$refs.lines);

            const near = new IntersectionObserver(([entry]) => {
                if (!entry.isIntersecting || !this.solid) return;
                near.disconnect();
                whenIdle(() => this.load());
            }, { rootMargin: '200px' });
            near.observe(this.$refs.view);

            // One effect per concern, so a pointer over the list does not
            // repaint the body and a moving clock does not move the camera.
            this.$watch('lens', () => { this.soft = true; });
            Alpine.effect(() => this.paint());
            Alpine.effect(() => {
                const mark = { lit: this.lit, group: this.group };
                if (this.ready) viewer.mark(mark);
            });
            Alpine.effect(() => this.follow(this.sel));
            Alpine.effect(() => this.ready && this.struck && viewer.strike(this.force(this.struck)));
            Alpine.effect(() => { this.tags; this.$nextTick(() => this.label()); });
            new ResizeObserver(() => this.settle()).observe(this.$refs.view);
            // The sheet over the page grows and shrinks with what it says.
            covering = new ResizeObserver(([{ target }]) => {
                if (this.sel && this.narrow && target.offsetHeight !== covered) this.follow(this.sel);
            });
        },

        /* The solid is what is on screen. */
        get showing() { return this.solid && this.ready },
        get side() { return words.sides[this.quarter] },
        get closer() { return this.nearness > 1.02 },
        get closest() { return this.nearness > CLOSEST },

        choose(solid) {
            this.solid = solid;
            remember(VIEW_KEY, solid ? '3d' : 'flat');
            if (solid) this.load();
        },

        async load() {
            if (viewer || this.loading) return;
            this.loading = true;
            this.progress = 0.1;
            try {
                const { mount } = await import('./body3d/index.js');
                this.progress = 0.3;
                const mounted = await mount(this.$refs.stage, {
                    scale: this.scale,
                    organ: Boolean(this.systems.heart),
                    // A double tap says `open`: it never closes what the
                    // first of the two has opened.
                    onPick: (key, open = false) => {
                        if (!key) this.sel = null;
                        else if (!open || this.sel !== key) this.pick(key);
                    },
                    onHover: (key) => { this.lit = key; },
                    onProgress: (share) => { this.progress = share; },
                    onTurn: () => this.hasTurned(),
                    onFrame: (seen) => this.seen(seen),
                    onLost: () => this.lost(),
                });
                viewer = mounted;
                this.settle();
                viewer.read(this.readings);
                viewer.mark({ lit: this.lit, group: this.group });
                if (!this.sel) viewer.enter();
                this.progress = 1;
                this.ready = true;
                this.follow(this.sel);
            } catch (error) {
                // A failure here costs a view, not a feature: the flat map
                // is still on screen, and the switch goes with the solid.
                console.warn('The solid body is not available.', error);
                this.solid = false;
                this.offered = false;
            } finally {
                this.loading = false;
            }
        },
        /* Phones take the graphics context back when they need the memory. */
        lost() {
            viewer?.destroy();
            viewer = null;
            this.ready = false;
            callouts.clear();
            losses += 1;
            if (losses > 3) return;
            const again = () => (document.hidden
                ? document.addEventListener('visibilitychange', again, { once: true })
                : this.solid && this.load());
            again();
        },

        /* ------------------------------------------------- the figure */
        paint() {
            const { readings } = this;
            if (!this.showing) this.paintFlat();
            if (!this.ready) return;
            viewer.read(readings, { soft: this.soft });
            this.soft = false;
        },
        soft: false,
        /* The flat map takes its colours as variables: sixteen of them
           instead of a binding for every polygon. The outlines and the words
           of its zones belong to the same moment. */
        paintFlat() {
            const { flat } = this.$refs;
            Object.entries(this.readings).forEach(([zone, { fill }]) => {
                flat.style.setProperty(`--zone-${zone}`, fill);
                flat.querySelectorAll(`.bm-zone[data-zone="${zone}"]`).forEach((el) => el.setAttribute('aria-label', this.described(zone)));
                flat.querySelectorAll(`.bm-flag[data-zone="${zone}"]`).forEach((el) => el.toggleAttribute('data-spent', this.spent(zone)));
            });
        },
        /* How hard a session hit each zone, against the zone it hit most. */
        force(session) {
            const most = Math.max(1, ...Object.values(session.zones));

            return Object.fromEntries(Object.entries(session.zones).map(([zone, points]) => [zone, points / most]));
        },
        spent(zone) { return this.readings[zone].freshness < this.scale.bands.worked },
        get flagged() { return Object.keys(this.readings).some((zone) => this.spent(zone)) },

        /* What the stage leaves free for the figure: the head may rise
           between the two legends, the turntable stands on the buttons. */
        settle() {
            const small = this.$refs.view.clientWidth < 560;
            viewer?.inset({ top: small ? 2 : 18, right: 8, bottom: small ? 13 : 30, left: 8 });
        },
        pick(key) {
            // A callout leaves the page with the pick, so no pointer will
            // ever be seen leaving it.
            this.lit = null;
            this.toggle(key, this.narrow ? null : this.$root);
        },
        /* The camera goes where the selection is, and stays inside the part
           of the stage a sheet over the page does not cover. */
        follow(sel) {
            if (!this.ready) return;
            const key = this.zones[sel] || sel === 'heart' ? sel : null;
            if (!key || !this.narrow) {
                raised = null;
                viewer.select(key, key && this.clearing);

                return;
            }
            this.onceLaidOut(() => {
                if (this.sel !== sel || !viewer) return;
                const sheet = document.querySelector('.bm-sheet');
                if (sheet) covering.observe(sheet);
                covered = sheet?.offsetHeight ?? 0;
                // Once per pick: from then on the page is the reader's.
                viewer.select(key, this.free(covered, this.onStage && raised !== sel));
                raised = sel;
            });
        },
        /* The part of the stage between the tabs and the sheet, which is
           taken by its height, not by where it is: it is still sliding in.
           Where the pick was made on the stage, the page brings it up to
           the tabs first, or the sheet would cover the journey. */
        free(sheet, rise) {
            const box = this.$refs.view.getBoundingClientRect();
            const by = rise ? this.$root.getBoundingClientRect().top - tabsEnd() : 0;
            this.scrollPage(by);
            const top = Math.max(0, tabsEnd() - (box.top - by));
            const bottom = Math.max(0, box.bottom - by - (window.innerHeight - sheet));
            // Scrolled out of the way: then it is framed as if it were not.
            return box.height - top - bottom > 90
                ? { top: top + 8, right: 12, bottom: bottom + 8, left: 12 }
                : { top: 8, right: 12, bottom: 18, left: 12 };
        },

        hasTurned() {
            if (this.turned) return;
            this.turned = true;
            remember(TURNED_KEY, '1');
        },
        turn(way) {
            const quarter = Math.PI / 2;
            const at = viewer.goal.yaw / quarter;
            viewer.turnTo((way > 0 ? Math.floor(at + 0.05) + 1 : Math.ceil(at - 0.05) - 1) * quarter);
        },
        zoom(factor) { viewer.zoomBy(factor); },
        home() { viewer.home(); },
        steer(event) {
            const step = Math.PI / 12;
            const act = {
                ArrowLeft: () => viewer.turnBy(-step),
                ArrowRight: () => viewer.turnBy(step),
                '+': () => this.zoom(1.25),
                '=': () => this.zoom(1.25),
                '-': () => this.zoom(1 / 1.25),
                Home: () => this.home(),
                Escape: () => this.sel === null && this.home(),
            }[event.key];
            if (!act || !viewer || event.ctrlKey || event.metaKey || event.altKey) return;
            if (event.key !== 'Escape') event.preventDefault();
            act();
        },

        /* ------------------------------------------------- the labels */
        get allFresh() {
            const readings = Object.values(this.readings);

            // Nothing measured is not the same as nothing loaded.
            return this.lens === 'freshness' && readings.length > 0 && readings.every((reading) => reading.band === 'fresh');
        },
        get tags() {
            if (!this.showing || this.sel || this.playing) return [];
            // Heaviest first; which of them find room depends on the side
            // that faces the reader.
            const loaded = this.ranked.filter((zone) => (this.lens === 'freshness' ? this.readings[zone].band !== 'fresh' : this.weight(zone) > 0));
            const hurting = Object.keys(this.zones).filter((zone) => this.zones[zone].symptom && !loaded.includes(zone));

            return [...loaded, ...hurting].map((zone) => ({
                key: zone,
                name: this.zones[zone].label,
                symptom: this.zones[zone].symptom?.symptom ?? null,
                ...this.measure(zone),
            }));
        },
        measure(zone) {
            if (!this.readings[zone]) return { value: '–', note: null };
            if (this.lens !== 'freshness') {
                // Sets where any were counted, the days it was loaded on
                // where not: a run has no sets.
                const { sets, days } = this.zones[zone].windows[this.lens];

                return sets >= 1
                    ? { value: counted(Math.round(sets), words.sets), note: counted(days, words.onDays) }
                    : { value: counted(days, words.days), note: words.loaded };
            }
            const free = freeAt(this.timeline, zone, this.scale.freeFrom, this.t);

            return {
                value: `${this.readings[zone].freshness}\u00a0%`,
                note: free && free > this.t ? this.fmtFree(free) : null,
            };
        },
        /* A zone in one sentence, for whoever hears the flat map. */
        described(zone) {
            const { label } = this.zones[zone];
            if (this.lens !== 'freshness') {
                const { value, note } = this.measure(zone);

                return `${label}: ${value}, ${note}`;
            }
            const { band, freshness } = this.readings[zone];

            return words.zone.replace(':zone', label).replace(':band', this.scale.bandLabels[band]).replace(':percent', freshness);
        },
        fmtFree(at) {
            // Rounded up to the hour, a decay is not a train. Counted from
            // a midnight of the axis: not every place is whole hours away
            // from Greenwich.
            const { from } = this.timeline;
            const hour = from + Math.ceil((at - from) / 3600) * 3600;

            return words.free.replace(':day', this.fmtDay(hour)).replace(':hour', this.fmtHour(hour));
        },
        seen(seen) {
            view = seen;
            this.quarter = ((Math.round(seen.yaw / (Math.PI / 2)) % 4) + 4) % 4;
            if (seen.resting || Math.abs(this.nearness - seen.zoom) > 0.01) this.nearness = seen.zoom;
            this.label();
        },
        label() {
            if (!viewer || !view) return;
            if (!this.tags.length || view.zoom > 1.2) {
                callouts.clear();

                return;
            }
            const { clientWidth: width, clientHeight: height } = this.$refs.view;
            const { bottom, ...margins } = this.margins(width < 560);
            callouts.update(this.tags, view, viewer.zones, { width, ...margins, bottom: height - bottom }, reducedMotion());
        },
        /* What the labels keep clear of: the legend above them, the buttons
           below. */
        margins: (small) => (small
            ? { top: 62, right: 16, bottom: 58, left: 16 }
            : { top: 84, right: 24, bottom: 72, left: 24 }),
    });
}
