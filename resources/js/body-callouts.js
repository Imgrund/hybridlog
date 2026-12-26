/* ------------------------------------------------------------------ */
/* Labels beside the figure, tied to their muscle by a line.           */
/*                                                                      */
/* The text is HTML and stays where it is; only the end of its line      */
/* travels with the body. A label changes its column once its muscle has  */
/* clearly gone over to the other side, and leaves when the muscle        */
/* faces away.                                                          */
/* ------------------------------------------------------------------ */

const GAP = 10;
const BINS = 24;
/* How far past the middle a muscle has to be before its label follows. */
const CROSSING = 0.06;

export function createCallouts(view, lines) {
    const held = new Map();
    let pending = null;

    const bin = (yaw) => ((Math.round((yaw * 180) / Math.PI / (360 / BINS)) % BINS) + BINS) % BINS;
    const facing = (mask, k, side) => Boolean(mask & (1 << (side > 0 ? k : (BINS - k) % BINS)));

    /* A point on the zone that can be seen from here, near the last one. */
    function anchorOf(zone, state, solid, side) {
        const k = bin(solid.yaw);
        const candidates = zone.anchors
            .map(([x, y, z, mask], i) => ({ i, side, seen: facing(mask, k, side), at: [x * side, y, z] }))
            .filter((anchor) => anchor.seen);
        if (!candidates.length) return null;

        return candidates.find((anchor) => anchor.i === state?.i && anchor.side === state?.side) ?? candidates[0];
    }

    function layout(tags, solid, zones, room) {
        const middle = room.width / 2;
        const placed = tags.map((tag) => {
            const el = view.querySelector(`.tag[data-key="${tag.key}"]`);
            const zone = zones.get(tag.key);
            const state = held.get(tag.key);
            if (!el || !zone) return null;
            // Both halves of the body carry the muscle; the label takes the
            // one on its own side of the stage, so no line crosses the figure.
            const options = [1, -1].map((side) => anchorOf(zone, state, solid, side)).filter(Boolean)
                .map((anchor) => ({ ...anchor, point: solid.place(anchor.at) }));

            return options.length ? { tag, el, state, options, width: el.offsetWidth, height: el.offsetHeight } : { tag, el, options };
        }).filter(Boolean);

        placed.filter((item) => !item.options.length).forEach(({ tag, el }) => {
            el.dataset.off = '';
            held.delete(tag.key);
        });

        const open = placed.filter((item) => item.options.length);
        const count = { left: 0, right: 0 };
        const cost = (item, option, column) => {
            const side = column === 'left' ? -1 : 1;
            const over = side * (middle - option.point[0]);
            const stay = item.state?.column === column ? -CROSSING * room.width : 0;

            return Math.max(0, over) * 2.5 + Math.abs(option.point[0] - middle - side * middle) * 0.2 + stay;
        };
        open.map((item) => {
            const choices = item.options.flatMap((option) => ['left', 'right'].map((column) => ({ option, column, cost: cost(item, option, column) })));

            return { item, choices };
        }).forEach(({ item, choices }) => {
            const best = choices.map((c) => ({ ...c, cost: c.cost + count[c.column] * room.width * 0.16 }))
                .reduce((a, b) => (b.cost < a.cost ? b : a));
            count[best.column]++;
            Object.assign(item, { column: best.column, option: best.option });
        });

        ['left', 'right'].forEach((column) => {
            const items = open.filter((item) => item.column === column).sort((a, b) => a.option.point[1] - b.option.point[1]);
            const total = items.reduce((sum, item) => sum + item.height + GAP, -GAP);
            let floor = room.top;
            items.forEach((item, i) => {
                const rest = items.slice(i).reduce((sum, other) => sum + other.height + GAP, -GAP);
                const wish = item.option.point[1] - 0.55 * item.height;
                item.y = Math.max(floor, Math.min(room.bottom - rest, wish));
                floor = item.y + item.height + GAP;
            });
            if (total > room.bottom - room.top) items.forEach((item, i) => { item.squeezed = i > 0 && item.y + item.height > room.bottom; });
        });

        return open;
    }

    function draw(open, room, still) {
        let settled = true;
        const alive = new Set();
        const strokes = open.filter((item) => !item.squeezed).map((item) => {
            const { tag, el, column, option } = item;
            alive.add(tag.key);
            const left = column === 'left' ? room.left : room.width - room.right - item.width;
            const before = held.get(tag.key);
            const fresh = !before || before.column !== column;
            const y = fresh || still ? item.y : before.y + (item.y - before.y) * 0.22;
            if (Math.abs(y - item.y) > 0.4) settled = false;
            held.set(tag.key, { i: option.i, side: option.side, column, y });
            el.style.transform = `translate(${left.toFixed(1)}px, ${y.toFixed(1)}px)`;
            el.dataset.column = column;
            if (fresh) {
                // Enters from nothing instead of sliding across the figure.
                el.dataset.off = '';
                requestAnimationFrame(() => delete el.dataset.off);
            } else {
                delete el.dataset.off;
            }
            const base = y + (el.querySelector('.tag-name')?.offsetHeight ?? 18) + 5;
            const [px, py] = option.point;
            const outer = column === 'left' ? left : left + item.width;
            const inner = column === 'left' ? left + item.width + 4 : left - 4;

            return `<path d="M${outer.toFixed(1)} ${base.toFixed(1)}H${inner.toFixed(1)}L${px.toFixed(1)} ${py.toFixed(1)}"/>`
                + `<circle cx="${px.toFixed(1)}" cy="${py.toFixed(1)}" r="${tag.symptom ? 5 : 3}"${tag.symptom ? ' class="is-symptom"' : ''}/>`;
        });
        view.querySelectorAll('.tag').forEach((el) => {
            if (!alive.has(el.dataset.key)) {
                el.dataset.off = '';
                held.delete(el.dataset.key);
            }
        });
        lines.innerHTML = strokes.join('');

        return settled;
    }

    return {
        /** Lays the labels out for the view `solid` describes, or clears them. */
        update(tags, solid, zones, room, still) {
            cancelAnimationFrame(pending);
            const settled = draw(layout(tags, solid, zones, room), room, still);
            if (!settled && solid.resting) {
                pending = requestAnimationFrame(() => this.update(tags, solid, zones, room, still));
            }
        },
        clear() {
            cancelAnimationFrame(pending);
            view.querySelectorAll('.tag').forEach((el) => { el.dataset.off = ''; });
            lines.replaceChildren();
        },
    };
}
