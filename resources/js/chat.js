import Alpine from '@alpinejs/csp';
import { bodyMap } from './body-map.js';
import { body3d } from './body-stage.js';
import { compose } from './compose.js';

/* ------------------------------------------------------------------ */
/* The body map inside a chat.                                         */
/*                                                                      */
/* The page (resources/views/mcp/body-map.blade.php) arrives empty and   */
/* the same for everybody. The chat hands over what the tool answered,   */
/* and from there on the state, the stage and the axis are the           */
/* dashboard's own. What this file adds is the room a chat leaves them.  */
/* ------------------------------------------------------------------ */

/* App\Mcp\Resources\BodyMapApp::META */
const META = 'hybridlog/body-map';
/* From here on the moment of the answer is a date and no longer "now". */
const STALE = 3600;

const root = document.documentElement;

window.Alpine = Alpine;

const room = Alpine.reactive({ expandable: false });

/* The stylesheet asks the system for its theme. A chat has one of its own,
   so those questions are answered here. Safari may run this file before the
   stylesheet beside it has arrived, and then there are none to answer. */
const asked = (rules) => [...rules].flatMap(({ media, cssRules = [] }) => {
    const theme = media?.mediaText.match(/^\(prefers-color-scheme: (light|dark)\)$/)?.[1];

    return theme ? [{ media, theme }, ...asked(cssRules)] : asked(cssRules);
});
const styles = document.querySelector('link[rel="stylesheet"]');
if (!styles.sheet) await new Promise((ready) => styles.addEventListener('load', ready));
const questions = asked(styles.sheet.cssRules);
const system = window.matchMedia('(prefers-color-scheme: light)');

/* The theme, the height and the edges the chat gives the page. */
function furnish({ theme, displayMode, availableDisplayModes, containerDimensions: given, safeAreaInsets }) {
    const height = given?.maxHeight ?? given?.height;
    root.style.colorScheme = theme ?? (system.matches ? 'light' : 'dark');
    if (theme) questions.forEach((question) => { question.media.mediaText = question.theme === theme ? 'all' : 'not all'; });
    root.dataset.mode = displayMode ?? 'inline';
    root.style.setProperty('--max-height', height ? `${height}px` : '100rem');
    ['top', 'right', 'bottom', 'left'].forEach((side) => root.style.setProperty(`--safe-${side}`, `${safeAreaInsets?.[side] ?? 0}px`));
    room.expandable = displayMode !== 'fullscreen' && Boolean(availableDisplayModes?.includes('fullscreen'));
}

function draw(app, { map: state, axis, stage: spoken, words }) {
    const stage = body3d(spoken);
    const zones = Object.values(state.zones);

    root.lang = state.locale;
    Alpine.data('map', () => compose(bodyMap(state), {
        axis,
        words,
        hurting: zones.some((zone) => zone.symptom),
        unknown: zones.some((zone) => !zone.hasData),
        /* What the way back from the axis is called. */
        get present() { return Date.now() / 1000 - this.timeline.now > STALE ? this.fmtDate(this.timeline.now) : words.now },
        isStruck(id) { return this.struck?.id === id },
    }));
    Alpine.data('figure', () => compose(stage, {
        /* A detail stands on the stage here, not beside it. */
        narrow: false,
        init() {
            stage.init.call(this);
            Object.entries(this.zones).filter(([, zone]) => !zone.hasData).forEach(([key, { label }]) => {
                this.$refs.flat.style.setProperty(`--zone-${key}`, 'url(#nodata-anterior)');
                this.$refs.flat.querySelectorAll(`.bm-zone[data-zone="${key}"]`).forEach((el) => el.setAttribute('aria-label', `${label}: ${words.unknown}`));
            });
            this.$watch('sel', (sel, before) => this.onceLaidOut(() => this.passOn(before)));
        },
        /* A label leaves with the pick it made, and the cross with the end of
           it. Whoever stood on one of them goes on from the body. */
        passOn(before) {
            const { activeElement: held, body } = document;
            if (held !== body && held.checkVisibility()) return;
            const next = this.showing ? this.$refs.stage : this.$refs.flat.querySelector(`.bm-zone[data-zone="${before}"]`);
            next?.focus({ preventScroll: true });
        },
        /* There is no list of the muscles beside this body. Up and down go
           through them on it. */
        steer(event) {
            const way = { ArrowUp: -1, ArrowDown: 1 }[event.key];
            if (!way || event.ctrlKey || event.metaKey || event.altKey) {
                stage.steer.call(this, event);
            } else {
                event.preventDefault();
                this.step(way);
            }
        },
        get percent() { return Math.round(this.progress * 100) },
        get lastFamily() { return this.lastSession?.family ?? '' },

        get picked() {
            const zone = this.zones[this.sel];
            const reading = this.readings[this.sel];
            const sets = this.tense === 'now' ? Math.round(zone?.windows?.[7].sets ?? 0) : 0;

            return {
                name: zone?.label ?? '',
                symptom: zone?.symptom?.symptom ?? '',
                value: reading ? this.measure(this.sel).value : '',
                band: reading ? this.scale.bandLabels[reading.band] : words.unknown,
                free: reading ? this.measure(this.sel).note ?? '' : '',
                sets: sets ? words.weekSets[sets === 1 ? 0 : 1].replace(':sets', sets) : '',
            };
        },
        /* The detail is written above the figure, or beside it. */
        get clearing() {
            return this.$refs.view.clientWidth < 560
                ? { top: 112, right: 12, bottom: 52, left: 12 }
                : { top: 24, right: 24, bottom: 52, left: 200 };
        },
        /* The labels keep to the body where the chat is wider than it needs. */
        margins(small) {
            const { clientWidth: width, clientHeight: height } = this.$refs.view;
            const { top, bottom } = stage.margins(small);
            const side = Math.max(4, width / 2 - 0.62 * height);

            return { top: Math.max(top, this.$refs.legend.offsetHeight + 12), right: side, bottom, left: side };
        },

        get expandable() { return room.expandable },
        /* A chat may refuse. Then there is nothing the button is for. */
        async expand() {
            const { mode } = await app.requestDisplayMode('fullscreen').catch(() => ({}));
            if (mode !== 'fullscreen') room.expandable = false;
        },
    }));
    delete document.querySelector('[data-waiting]').dataset.waiting;
    Alpine.start();
}

window.chat.then((app) => {
    let given = {};
    let drawn = false;
    let repeated = false;
    const leave = () => { if (!drawn) window.leave(); };

    async function show(result) {
        const data = result._meta?.[META];
        if (drawn) return;
        if (data) {
            root.hidden = false;
            try {
                draw(app, data);
                drawn = true;
            } catch (error) {
                console.warn('The body map cannot be read.', error);
                leave();
            }
        } else if (data === undefined && !result.isError && !repeated && app.getHostCapabilities()?.serverTools) {
            // Opened again later, a chat may have kept the words of an
            // answer and not what travelled beside them.
            repeated = true;
            const name = app.getHostContext()?.toolInfo?.tool.name ?? 'get-muscle-map-tool';
            await app.callServerTool(name, given).then(show, leave);
        } else {
            leave();
        }
    }

    app.onHostContextChanged(furnish);
    // Where the chat names no theme the system's counts, at dusk as well.
    system.addEventListener('change', () => furnish(app.getHostContext() ?? {}));
    app.onToolInput((input) => { given = input.arguments ?? {}; });
    app.onToolResult(show);
    app.onToolCancelled(leave);
    app.autoResize();
});
