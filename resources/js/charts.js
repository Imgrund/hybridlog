/* ------------------------------------------------------------------ */
/* The load tab. The server draws every card, for the page and for any  */
/* other window the range switch asks for. What is left to the browser  */
/* is the day being looked at: pointing at one, in whichever card,      */
/* moves the playheads, the dots and the figures of all of them there.  */
/* ------------------------------------------------------------------ */

import { dayOf, figures, readouts, weekOf } from './load-readouts.js';

const RANGE_STORE_KEY = 'dashboard.range';

const page = () => window.__DASH__;

/* ------------------------------------------------------------ one day */
/* A day is how many of them it lies back: 0 is today, which is what the
   server printed and what the cards return to. */

/** Everything a day changes, found once per window. */
let nodes = null;
/** The day under the pointer, or null. */
let hovered = null;
/** The day that stays when the pointer leaves. */
let pinned = 0;
let shown = 0;

const format = figures(document.documentElement.lang);

const tag = (name, ...children) => {
    const el = document.createElement(name);
    el.append(...children);

    return el;
};

const mark = (family) => {
    const el = tag('i');
    el.className = 'kind';
    el.dataset.kind = family;

    return el;
};

/** One list row per session, or the word for a day without any. */
const rows = (sessions, row) => (sessions.length
    ? sessions.map((session) => tag('li', mark(session[0]), tag('span', session[1]), ...row(session)))
    : [tag('li', tag('span', page().words.none))]);

/** Readouts that are more than a text: shapes, and lists of sessions. */
const lists = {
    // Alone a session goes by its name, two go by their kinds, more by their number.
    kinds(ago, { sessions }) {
        const day = sessions[ago] ?? [];
        const { none, many } = page().words;
        if (day.length > 2) return tag('span', ...day.map(([family]) => mark(family)), tag('span', many.replace(':count', day.length)));

        return day.length === 0 ? none : day.map(([family, label]) => (
            tag('span', mark(family), tag('span', day.length === 2 ? label.split(': ')[0] : label))
        ));
    },
    sessions: (ago, { sessions }) => rows(sessions[ago] ?? [], ([, , load, minutes, pulse]) => [
        tag('span', `${page().words.load} `, tag('b', format.number(load))),
        tag('span', minutes == null ? '' : `${minutes} min`),
        tag('span', pulse == null ? '' : `${pulse} bpm`),
    ]),
    effects: (ago, { sessions }) => rows(sessions[ago] ?? [], (session) => ['aerobic', 'anaerobic'].map(
        (system, i) => tag('span', `${page().words[system]} `, tag('b', format.number(session[5 + i], 1))),
    )),
};

/** Elements by the day or week they stand for. */
function index(root, key) {
    const found = new Map();
    for (const el of root.querySelectorAll(`[data-${key}]`)) {
        const at = Number(el.dataset[key]);
        found.set(at, [...(found.get(at) ?? []), el]);
    }

    return found;
}

function collect(root) {
    return {
        root,
        // What each readout says about a day, by the name it carries.
        says: { ...readouts(format, page().words), ...lists },
        texts: [...root.querySelectorAll('[data-at]')].map((el) => {
            const [at, row] = el.dataset.at.split(':');

            return { el, at, row, today: [...el.childNodes] };
        }),
        dots: [...root.querySelectorAll('[data-dot]')].map((el) => {
            const [at, row] = el.dataset.dot.split(':');
            const { min, max, weeks } = el.closest('.plot').dataset;

            return {
                el, at, row, min: Number(min), max: Number(max),
                weekly: weeks !== undefined,
                slots: Number(weeks ?? el.closest('.tracks').dataset.days),
                today: { style: el.getAttribute('style'), hidden: el.hidden },
            };
        }),
        playheads: [...root.querySelectorAll('[data-playhead]')].map((el) => ({
            el, days: Number(el.closest('.tracks').dataset.days), flag: el.querySelector('[data-flag]'),
        })),
        slider: root.querySelector('[role="slider"]'),
        answer: root.querySelector('[data-status]'),
        cells: index(root, 'ago'),
        marks: index(root, 'session'),
        columns: index(root, 'week'),
    };
}

const lit = (ago) => [
    ...(nodes.cells.get(ago) ?? []), ...(nodes.marks.get(ago) ?? []),
    ...(nodes.columns.get(weekOf(ago, page().cursor)) ?? []),
];

function show(ago) {
    if (!nodes || ago === shown) return;
    const { cursor, words } = page();

    for (const { el, at, row, today } of nodes.texts) {
        const said = ago === 0 ? today : nodes.says[at](ago, cursor, row);
        el.replaceChildren(...(Array.isArray(said) ? said : [said]));
    }
    for (const { el, at, row, min, max, weekly, slots, today } of nodes.dots) {
        if (ago === 0) {
            el.setAttribute('style', today.style);
            el.hidden = today.hidden;
            continue;
        }
        const back = weekly ? weekOf(ago, cursor) : ago;
        const value = weekly ? cursor.exercises[row][back] : cursor[at][back];
        el.hidden = value == null || back >= slots;
        if (el.hidden) continue;
        el.style.setProperty('--x', (slots - back - 0.5) / slots);
        el.style.setProperty('--y', Math.min(1, Math.max(0, (value - min) / (max - min))));
    }
    for (const { el, days, flag } of nodes.playheads) {
        el.hidden = ago >= days;
        el.style.setProperty('--x', (days - ago - 0.5) / days);
        flag.textContent = ago === 0 ? words.today : cursor.names[ago];
    }

    nodes.root.toggleAttribute('data-away', ago !== 0);
    lit(shown).forEach((el) => el.removeAttribute('data-lit'));
    lit(ago).forEach((el) => el.setAttribute('data-lit', ''));
    nodes.answer?.setAttribute('data-status', cursor.status[ago]);
    if (nodes.slider) {
        const say = (at) => `${words[at]} ${nodes.says[at](ago, cursor)}`;
        nodes.slider.setAttribute('aria-valuenow', -ago);
        nodes.slider.setAttribute('aria-valuetext', `${ago === 0 ? words.today : cursor.names[ago]}: ${say('fitness')}, ${say('fatigue')}, ${say('form')}`);
    }
    shown = ago;
}

function hover(ago) {
    hovered = ago;
    show(hovered ?? pinned);
}

/** The calendar is entered where the reader is: on the pinned day. */
function pin(ago) {
    const stop = (day, tabindex) => nodes.cells.get(day)?.[0].setAttribute('tabindex', tabindex);
    if (nodes.cells.has(ago)) {
        nodes.cells.forEach((_, day) => stop(day, day === ago ? 0 : -1));
    }
    pinned = ago;
    hovered = null;
    show(ago);
}

/** The day an element stands for, under this x where it is a stretch of them. */
function dayAt(target, x) {
    const { cursor } = page();
    const cell = target?.closest('[data-ago], [data-session], [data-week]');
    if (cell?.dataset.week) return dayOf(Number(cell.dataset.week), cursor);
    if (cell) return Number(cell.dataset.ago ?? cell.dataset.session);

    const field = target?.closest('.tracks, .lift-plot');
    if (!field) return null;
    const box = field.getBoundingClientRect();
    const slots = Number(field.dataset.days ?? field.dataset.weeks);
    const slot = Math.min(slots - 1, Math.max(0, Math.floor(((x - box.left) / box.width) * slots)));
    const back = slots - 1 - slot;

    return field.dataset.days ? back : dayOf(back, cursor);
}

/** Older is to the left and up in every card, newer to the right and down. */
const STEPS = {
    slider: { ArrowLeft: 1, ArrowDown: 1, ArrowRight: -1, ArrowUp: -1, PageDown: 7, PageUp: -7, Home: Infinity, End: -Infinity },
    grid: { ArrowUp: 1, ArrowDown: -1, ArrowLeft: 7, ArrowRight: -7, Home: Infinity, End: -Infinity },
};

function listen(root) {
    /** A finger on its way: where it came down and what was pinned then. */
    let finger = null;

    root.addEventListener('pointerdown', ({ pointerType, target, clientX }) => {
        if (pointerType === 'touch') finger = { target, x: clientX, before: pinned, moved: false };
    });
    root.addEventListener('pointermove', ({ pointerType, target, clientX, clientY }) => {
        if (pointerType !== 'touch') {
            hover(dayAt(target, clientX));

            return;
        }
        if (!finger || (!finger.moved && Math.abs(clientX - finger.x) < 6)) return;
        finger.moved = true;
        // The events of a finger keep the target it came down on. A stretch
        // of days is read by x, single cells by what lies under the finger.
        const over = finger.target.closest('.tracks') ? finger.target : document.elementFromPoint(clientX, clientY);
        const ago = root.contains(over) ? dayAt(over, clientX) : null;
        if (ago !== null) pin(ago);
    });
    // The page took the gesture over for scrolling: it was never about a day.
    root.addEventListener('pointercancel', () => {
        if (finger?.moved) pin(finger.before);
        finger = null;
    });
    root.addEventListener('pointerup', () => { finger = null; });
    root.addEventListener('pointerleave', () => hover(null));

    root.addEventListener('click', ({ target, clientX }) => {
        const way = target.closest('[data-today]');
        // Back at today the way there is gone. Whoever stood on it with the
        // keyboard goes on from its card and not from the top of the page.
        if (way && way === document.activeElement) {
            const card = way.closest('[data-card]');
            card.tabIndex = -1;
            card.focus({ preventScroll: true });
        }
        const ago = way ? 0 : dayAt(target, clientX);
        if (ago !== null) pin(ago);
    });
    root.addEventListener('focusin', ({ target }) => {
        if (target.dataset.ago) pin(Number(target.dataset.ago));
    });
    root.addEventListener('keydown', (event) => {
        const role = event.target.closest('[role="grid"]') ? 'grid' : event.target.getAttribute('role');
        if (event.key === 'Escape' && shown !== 0) {
            pin(0);
            if (role === 'grid') nodes.cells.get(0)[0].focus();

            return;
        }
        const step = STEPS[role]?.[event.key];
        if (step === undefined || event.ctrlKey || event.metaKey || event.altKey) return;
        event.preventDefault();
        const oldest = role === 'grid' ? Math.max(...nodes.cells.keys()) : Number(event.target.dataset.days) - 1;
        const next = Math.min(oldest, Math.max(0, pinned + step));
        if (role === 'grid') nodes.cells.get(next).at(0).focus();
        else pin(next);
    });
}

/** Takes up freshly drawn cards, on the day the reader was looking at. */
function mount() {
    const root = document.querySelector('[data-load]');
    if (!root || !page()?.cursor) return;
    if (!nodes) listen(root);
    nodes = collect(root);
    shown = 0;
    pin(pinned < page().cursor.names.length ? pinned : 0);
}

/* --------------------------------------------------------- one window */

const validRanges = () => page()?.rangeOptions ?? [];

function storedRange() {
    const v = parseInt(localStorage.getItem(RANGE_STORE_KEY) ?? '', 10);
    // The span check is not redundant with the allowlist: a range remembered
    // while the mirror was wider (a demo, another account) would otherwise be
    // restored onto a stage the switch now renders disabled, leaving the
    // group showing a selection nobody can move off.
    const limit = page()?.rangeLimit ?? Infinity;

    return validRanges().includes(v) && v <= limit ? v : null;
}

let rangeBusy = false;

/* Swaps one window for another. The cards dim in place while loading and
   return to full strength with the new data.
   Trust boundary: the fragments come only from our own authenticated
   same-origin endpoint and are Blade-escaped there, the names an athlete
   typed on the watch included. */
async function applyRange(days) {
    if (rangeBusy || !page()) return false;
    rangeBusy = true;
    const region = document.querySelector('[data-chart-region]');
    region?.setAttribute('data-range-busy', '');
    region?.setAttribute('aria-busy', 'true');
    try {
        const res = await fetch(`${page().chartsUrl}?days=${days}`, {
            headers: { Accept: 'application/json' },
        });
        if (!res.ok) throw new Error(`range fetch failed: ${res.status}`);
        const { range, cursor, cards } = await res.json();
        for (const [name, html] of Object.entries(cards)) {
            document.querySelector(`[data-card="${name}"]`).outerHTML = html;
        }
        Object.assign(page(), { range, cursor });
        mount();
        localStorage.setItem(RANGE_STORE_KEY, String(range));
        window.dispatchEvent(new CustomEvent('dashboard:range-applied', { detail: { days: range } }));
        return true;
    } finally {
        rangeBusy = false;
        region?.removeAttribute('data-range-busy');
        region?.removeAttribute('aria-busy');
    }
}

export const rangeSwitch = (ranges, initial, limit = Infinity) => ({
    ranges,
    limit,
    active: initial,
    error: false,

    // A stage the mirror cannot fill is rendered disabled, so the pointer
    // already cannot reach it. Arrow keys have to agree: a roving tabindex
    // that lands on a disabled radio is a keyboard dead end, and the group
    // would report a selection the server was never asked for.
    reachable(days) {
        return days <= this.limit;
    },

    init() {
        // First paint always matches the server payload. A remembered range
        // is restored after that paint, so a slow network can never leave an
        // otherwise complete dashboard looking blank.
        this.active = initial;
        window.addEventListener('dashboard:range-applied', (e) => {
            this.active = e.detail.days;
            this.error = false;
        });
    },

    async select(days) {
        if (!this.reachable(days) || days === this.active || rangeBusy) return;
        const prev = this.active;
        this.active = days;
        this.error = false;
        try {
            if (!(await applyRange(days))) this.active = prev;
        } catch {
            this.active = prev;
            this.error = true;
        }
    },

    // Walks in the asked-for direction until it lands on a stage that can be
    // drawn, wrapping as before. Bounded by the list length, so a mirror too
    // young for any stage stops instead of circling.
    move(step) {
        const n = this.ranges.length;
        let i = this.ranges.indexOf(this.active);
        for (let tried = 0; tried < n; tried++) {
            i = (i + step + n) % n;
            if (this.reachable(this.ranges[i])) return this.moveTo(i);
        }
    },

    moveTo(index) {
        const days = this.ranges[index];
        if (!this.reachable(days)) return;
        this.select(days);
        this.$nextTick(() => document.getElementById('range-' + days)?.focus());
    },

    // Home and End mean the ends of what can be chosen, not the ends of the
    // list. Pointed at a disabled stage they would do nothing at all, which
    // reads as a broken key rather than an unavailable window.
    moveToEdge(last) {
        const reachable = this.ranges.filter((d) => this.reachable(d));
        const days = last ? reachable.at(-1) : reachable[0];
        if (days !== undefined) this.moveTo(this.ranges.indexOf(days));
    },
});

/* The page is complete as the server sent it. Restoring a remembered window
   is a progressive update after usable content already exists. */
async function boot() {
    mount();
    const want = storedRange();
    if (page() && want !== null && want !== page().range) {
        try {
            await applyRange(want);
        } catch {
            /* The shipped default remains fully usable. */
        }
    }
}

document.addEventListener('DOMContentLoaded', boot);
