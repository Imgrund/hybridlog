import Alpine from 'alpinejs';
import { courseOf, dayIndex, dayPosition, freeTimes, lastAt, limitAt, momentAt, weekAt } from './muscle-insights.js';
import { freeAt, loadAt } from './muscle-model.js';

/* Everything the cards ask of the model at one moment. Each step along the
   axis replaces `readings` as a whole, so that object is the moment's
   identity and the three cards share one evaluation of it. */
let current = { readings: null };

function momentOf(state) {
    const readings = Alpine.raw(state.readings);
    if (current.readings !== readings) {
        const timeline = Alpine.raw(state.timeline);
        const t = state.t;
        const free = freeTimes(timeline, Object.keys(readings), state.scale.freeFrom, t);
        current = { readings, timeline, t, free };
    }

    return current;
}

/* MuscleTimeline::clock(): to the hour, rounded up, in the words the server prints. */
function clockIn(timeline, words) {
    const parts = new Intl.DateTimeFormat('en-US', {
        timeZone: timeline?.tz, weekday: 'short', hour: 'numeric', minute: 'numeric', second: 'numeric', hourCycle: 'h23',
    });
    const at = (t) => Object.fromEntries(parts.formatToParts(t * 1000).map(({ type, value }) => [type, value]));
    const weekday = (name) => words.weekdays[['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'].indexOf(name)];

    return (freeAt, t) => {
        if (freeAt <= t) return words.free;
        const { minute, second } = at(freeAt);
        const past = Number(minute) * 60 + Number(second);
        const hour = at(freeAt + (past ? 3600 - past : 0));

        return words.clock.replace(':day', weekday(hour.weekday)).replace(':hour', Number(hour.hour));
    };
}

/* Writing a node that already says so costs a style pass per step. */
function write(node, text) {
    if (node.textContent !== text) node.textContent = text;
}

/* A mouse resting on a mark points at it, and so does the keyboard. A finger
   leaves nothing behind that could take the light away again. */
const points = ({ type, pointerType, target }) => (type === 'focusin'
    ? target.matches(':focus-visible')
    : pointerType !== 'touch');

/**
 * The zone ledger. Nested inside bodyMap like the other parts, so the moment
 * on screen, the readings and the selection are reached through `this` and
 * never copied. The nodes stay in the closure: on `this` Alpine would wrap
 * every one of them in a proxy.
 */
function ledger(words) {
    let rows = [];
    let board;
    let axis;
    let flag;
    let clock;

    return {
        init() {
            clock = clockIn(Alpine.raw(this.timeline), words);
            board = this.$el;
            axis = board.querySelector('.ledger-axis');
            flag = axis.querySelector('.ledger-flag');
            rows = [...board.querySelectorAll('tr[data-zone]')].map((el) => ({
                el,
                zone: el.dataset.zone,
                button: el.querySelector('button'),
                fresh: el.querySelector('.ledger-fresh b'),
                sets: el.querySelector('.ledger-sets b'),
                bullet: el.querySelector('.bullet'),
                free: el.querySelector('.ledger-free'),
            }));
        },

        /* The moment: playhead and figures. */
        paint() {
            if (!this.timeline) return;
            const { readings, timeline, t, free } = momentOf(this);
            const day = dayIndex(timeline, t);
            axis.style.setProperty('--x', dayPosition(timeline, t).toFixed(4));
            axis.style.setProperty('--day', day);
            write(flag, this.at === null ? words.now : words.days[day]);

            for (const row of rows) {
                const reading = readings[row.zone];
                if (!reading) continue;
                const { sets } = weekAt(timeline, row.zone, t);
                write(row.fresh, String(reading.freshness));
                write(row.sets, sets.toLocaleString(this.locale));
                row.bullet.style.setProperty('--v', Math.min(1, sets / words.setsScale).toFixed(3));
                write(row.free, clock(free[row.zone], t));
                row.free.toggleAttribute('data-free', free[row.zone] <= t);
            }
        },

        /* What the reader points at, here or anywhere else on the tab. */
        mark() {
            const { lit, sel, group } = this;
            for (const { el, zone, button } of rows) {
                el.classList.toggle('is-lit', lit === zone);
                el.classList.toggle('is-back', group !== null && !group.includes(zone));
                el.classList.toggle('is-open', sel === zone);
                button.setAttribute('aria-pressed', sel === zone);
            }
        },
        point(event) {
            if (points(event)) this.lit = event.target.closest('tr')?.dataset.zone ?? null;
        },

        pick({ target }) {
            const row = target.closest('tbody tr');
            if (!row) return;
            const { zone } = row.dataset;
            const { day } = target.closest('td')?.dataset ?? {};
            if (day !== undefined) this.go(Number(day));
            // A cell of the open zone moves the moment and leaves it open.
            if (zone && (day === undefined || this.sel !== zone)) this.toggle(zone, row);
        },
        /* To the end of a day, which is what its cell shows; today's shows now. */
        go(day) {
            const { days, to, now } = this.timeline;
            this.playing = false;
            if (day === dayIndex(this.timeline, now)) this.toNow();
            else this.seek((days[day + 1] ?? to) - 60);
        },

        /* One tab stop for the whole matrix, the arrows walk it. */
        walk(event) {
            const cell = event.target.closest('[tabindex]');
            if (!cell) return;
            if (['Enter', ' '].includes(event.key) && cell.matches('td')) {
                event.preventDefault();
                cell.click();

                return;
            }

            const lines = [...board.querySelectorAll('tbody tr')].map((tr) => [...tr.querySelectorAll('[tabindex]')]);
            const y = lines.findIndex((line) => line.includes(cell));
            const column = (line) => (cell.dataset.day === undefined
                ? line.find((el) => el.matches('button')) ?? line[0]
                : line.find((el) => el.dataset.day === cell.dataset.day) ?? line.at(-1));
            const x = lines[y].indexOf(cell);
            const next = {
                ArrowLeft: () => lines[y][x - 1],
                ArrowRight: () => lines[y][x + 1],
                ArrowUp: () => lines[y - 1] && column(lines[y - 1]),
                ArrowDown: () => lines[y + 1] && column(lines[y + 1]),
                Home: () => (event.ctrlKey ? lines[0][0] : lines[y][0]),
                End: () => (event.ctrlKey ? lines.at(-1).at(-1) : lines[y].at(-1)),
            }[event.key]?.();
            if (!next) return;
            event.preventDefault();
            cell.tabIndex = -1;
            next.tabIndex = 0;
            next.focus();
        },
    };
}

/**
 * What each kind of session waits for. Looking at one shows its zones on the
 * figure; a tap keeps them there until the next one.
 */
function outlook(words) {
    let rows = [];
    let clock;

    return {
        /* The zones a tap holds, null while nothing is held. */
        held: null,

        init() {
            clock = clockIn(Alpine.raw(this.timeline), words);
            rows = [...this.$el.querySelectorAll('.outlook-row')].map((el) => ({
                el,
                zones: el.dataset.zones.split(' '),
                when: el.querySelector('.outlook-when'),
                zone: el.querySelector('.outlook-limit span'),
                figure: el.querySelector('.outlook-limit b'),
            }));
            // Behind an open detail there is no row left to let go of.
            this.$watch('sel', (key) => key && this.hold(null));
        },

        paint() {
            const { readings, t, free } = momentOf(this);
            for (const row of rows) {
                const limit = limitAt(row.zones, readings, free);
                if (!limit) continue;
                const ready = limit.freeAt <= t;
                row.el.dataset.state = ready ? 'free' : 'held';
                row.el.style.setProperty('--f', limit.freshness);
                row.el.style.setProperty('--c', readings[limit.zone].fill);
                write(row.when, ready ? words.free : words.from.replace(':moment', clock(limit.freeAt, t)));
                write(row.zone, this.zones[limit.zone].label);
                write(row.figure, `${limit.freshness}\u00a0%`);
            }
        },

        point(event) {
            const row = points(event) && event.target.closest('.outlook-row');
            if (row) this.group = row.dataset.zones.split(' ');
        },
        pick({ target }) {
            const row = target.closest('.outlook-row');
            if (row) this.hold(row.getAttribute('aria-pressed') === 'true' ? null : row);
        },
        hold(row) {
            this.held = row ? row.dataset.zones.split(' ') : null;
            this.group = this.held;
            for (const { el } of rows) el.setAttribute('aria-pressed', el === row);
        },
    };
}

/**
 * One zone over the axis. The course is drawn once per opened zone; a step
 * along the axis only moves the cursor and rewrites the figures.
 */
function detail(words) {
    let clock;
    let out;
    let plot;
    let cursor;
    let top = 100;

    return {
        init() {
            this.keepFocus();
            if (!this.timeline) return;
            clock = clockIn(Alpine.raw(this.timeline), words);
            out = Object.fromEntries([...this.$el.querySelectorAll('[data-out]')].map((el) => [el.dataset.out, el]));
            plot = this.$el.querySelector('.course-plot');
            cursor = plot?.querySelector('.course-cursor');
        },

        open() {
            const zone = this.sel;
            if (!this.zones[zone]?.hasData) return;
            const timeline = Alpine.raw(this.timeline);
            const course = courseOf(timeline, zone);
            const x = (t) => dayPosition(timeline, t);

            // A quiet zone would be a ripple on the floor of a scale made for
            // the loudest one. Colour goes on saying how much it is.
            top = Math.min(100, Math.max(40, Math.ceil(Math.max(...course.map(({ load }) => load)) / 10 + 0.5) * 10));
            const at = ({ t, load }) => `${(x(t) * 1000).toFixed(1)} ${(100 - (load / top) * 100).toFixed(1)}`;
            const line = (samples) => `M${samples.map(at).join('L')}`;
            const area = (samples) => `${line(samples)}V100H${(x(samples[0].t) * 1000).toFixed(1)}Z`;
            const now = course.findIndex(({ t }) => t >= timeline.now);
            const [past, ahead] = [course.slice(0, now + 1), course.slice(now)];
            const paths = plot.querySelectorAll('path');
            [area(past), area(ahead), line(past), line(ahead)].forEach((d, i) => paths[i].setAttribute('d', d));
            plot.querySelector('linearGradient').setAttribute('y2', String(100 - 10000 / top));
            plot.style.setProperty('--free', (100 - this.scale.bands.fresh) / top);

            // The sessions that would tint the zone on their own, on the crest
            // each of them raised.
            const visible = (this.scale.neutralBelow / 100) * timeline.ceiling;
            plot.querySelector('.course-marks').replaceChildren(...timeline.sessions
                .filter((s) => s.zones[zone] >= visible && s.at >= timeline.from)
                .map((s) => {
                    const mark = document.createElement('i');
                    const t = Math.min(s.at, timeline.now);
                    mark.className = 'kind';
                    mark.dataset.kind = s.family;
                    mark.title = [this.fmtDate(t), s.label].join(' · ');
                    mark.style.setProperty('--x', x(t));
                    mark.style.setProperty('--y', loadAt(timeline, zone, t) / top);

                    return mark;
                }));

            // Where the projection comes back under the threshold.
            const back = freeAt(timeline, zone, this.scale.freeFrom, timeline.now);
            const point = plot.querySelector('.course-back');
            point.hidden = back <= timeline.now || back > timeline.to;
            const name = point.nextElementSibling;
            for (const el of [point, name]) el.style.setProperty('--x', x(Math.min(back, timeline.to)));
            write(name, point.hidden ? '' : clock(back, timeline.now));
        },

        paint() {
            const zone = this.sel;
            const about = this.zones[zone];
            if (!about?.hasData) return;
            const { readings, timeline, t, free } = momentOf(this);
            const now = this.at === null;
            const reading = readings[zone];
            // At now the figures the server printed, so that a rounding can
            // never make the panel disagree with the page around it.
            const { sessions, count, ...week } = weekAt(timeline, zone, t);
            const { volume, sets, measuredShare } = now ? about.windows[7] : week;
            const last = lastAt(timeline, zone, t);
            const number = (n) => n.toLocaleString(this.locale);

            cursor.style.setProperty('--x', dayPosition(timeline, t).toFixed(4));
            cursor.style.setProperty('--y', (reading.load / top).toFixed(3));
            write(cursor.querySelector('.ledger-flag'), now ? words.now : this.fmtMoment(t));

            write(out.advice, words.advice[reading.band]);
            write(out.free, free[zone] > t ? clock(free[zone], t) : words.atOnce);
            write(out.freeNote, free[zone] > t ? words.projection : '');
            write(out.last, last ? this.fmtDate(last.session.anchor) : '–');
            const ago = (days) => (now ? this.relDays(days) : words.before[Math.min(days, 2)].replace(':days', days));
            write(out.lastNote, last ? ago(last.days) : '');
            write(out.sets, number(sets));
            out.sets.nextElementSibling.style.setProperty('--v', Math.min(1, sets / words.setsScale).toFixed(3));
            write(out.volume, number(volume));
            write(out.volumeNote, count ? words.sessions[count === 1 ? 0 : 1].replace(':count', count) : '');
            write(out.measured, measuredShare === null
                ? ''
                : (measuredShare < 50 ? words.estimated : words.measured).replace(':percent', measuredShare));

            const list = this.$root.querySelector('.sources ol');
            list.replaceChildren(...sessions.map(({ session, share }) => {
                const row = document.createElement('li');
                row.style.setProperty('--v', share / 100);
                row.toggleAttribute('data-estimated', !session.measured);
                const kind = document.createElement('i');
                kind.className = 'kind';
                kind.dataset.kind = session.family;
                row.append(kind, ...[session.label, this.fmtDate(session.anchor), `${share}\u00a0%`].map((text) => {
                    const part = document.createElement('span');
                    part.textContent = text;

                    return part;
                }));

                return row;
            }));
            list.parentElement.hidden = sessions.length === 0;
        },

        /* The keyboard goes where the reader went: into the panel when it
           covers what opened it, and back there when it closes. */
        keepFocus() {
            const { panel } = this.$refs;
            let opener = null;
            // Remembered rather than asked for: by the time `sel` has changed
            // the pressed element may be hidden and out of focus already.
            let last = document.body;
            document.addEventListener('focusin', ({ target }) => { last = target; });
            this.$watch('sel', (key) => {
                const inside = panel.contains(last);
                if (key && !inside) opener = last;
                const next = key
                    ? !this.narrow && last.closest('.outlook') && panel.querySelector('.bm-sheet-close')
                    : inside && opener;
                if (next) this.$nextTick(() => next.focus({ preventScroll: true }));
            });
        },

        /* The course answers to a finger as well: a tap or a drag along it
           moves the moment. The ledger's cells are the way there without a
           pointer. */
        grab(event) {
            event.currentTarget.setPointerCapture(event.pointerId);
            this.playing = false;
            this.aim(event);
        },
        drag(event) {
            if (event.currentTarget.hasPointerCapture(event.pointerId)) this.aim(event);
        },
        aim({ clientX }) {
            const box = plot.getBoundingClientRect();
            const x = (clientX - box.left) / box.width;
            // Now is a target a few pixels wide and the one most often aimed at.
            const near = Math.abs(x - dayPosition(this.timeline, this.timeline.now)) * box.width < 6;
            if (near) this.toNow();
            else this.seek(momentAt(this.timeline, x));
        },
    };
}

const parts = { ledger, outlook, detail };

/** What the figure means for the next session: one component per card. */
export function bodyInsights(part, words) {
    return parts[part](words);
}
