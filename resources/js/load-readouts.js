/* ------------------------------------------------------------------ */
/* What the load tab says about a day that is not today. The server      */
/* prints today itself (App\Garmin\NumberFormat), and nobody may be able  */
/* to tell from a figure which of the two wrote it.                      */
/* ------------------------------------------------------------------ */

export function figures(locale) {
    const digits = [0, 1, 2].map((places) => new Intl.NumberFormat(locale, {
        minimumFractionDigits: places, maximumFractionDigits: places,
    }));
    const upToOne = new Intl.NumberFormat(locale, { maximumFractionDigits: 1 });
    const number = (value, places = 0) => (value == null ? '–' : digits[places].format(value));

    return {
        number,
        upToOne: (value) => (value == null ? '–' : upToOne.format(value)),
        signed(value) {
            const whole = Math.round(Math.abs(value ?? 0));

            return `${whole === 0 ? '' : value > 0 ? '+' : '−'}${number(value == null ? null : whole)}`;
        },
    };
}

/** How many weeks back a day lies: 0 is the running one. */
export const weekOf = (ago, { weekday }) => Math.max(0, Math.ceil((ago - weekday) / 7));

/** The day a week is asked about: its last one, or today while it runs. */
export const dayOf = (week, { weekday }) => (week === 0 ? 0 : weekday + 1 + (week - 1) * 7);

/** The load of a day, null where nobody trained. */
const loadOf = (sessions) => sessions?.reduce((sum, [, , load]) => sum + load, 0) || null;

/** One text per readout, by the name it carries in `data-at`. */
export function readouts({ number, signed, upToOne }, words) {
    const plain = (series, places = 0) => [series, (ago, cursor) => number(cursor[series][ago], places)];
    const week = (ago, cursor) => cursor.weeks[weekOf(ago, cursor)] ?? [];

    return {
        ...Object.fromEntries(['acute', 'chronic', 'fitness', 'fatigue', 'night', 'mean', 'rhr'].map((series) => plain(series))),
        ratio: plain('ratio', 2)[1],
        word: (ago, { status }) => words.ratio[status[ago]],
        form: (ago, { form }) => signed(form[ago]),
        day: (ago, { names }) => names[ago],
        name: (ago, { names }) => names[ago],
        load: (ago, { sessions }) => number(loadOf(sessions[ago])),
        week: (ago, cursor) => week(ago, cursor)[0] ?? '–',
        'week-strength': (ago, cursor) => number(week(ago, cursor)[1]),
        'week-minutes': (ago, cursor) => number(week(ago, cursor)[2]),
        exercise: (ago, cursor, row) => upToOne(cursor.exercises[row]?.[weekOf(ago, cursor)]),
        // Only what is printed for today can be older than the day it stands for.
        stamp: () => '',
    };
}
